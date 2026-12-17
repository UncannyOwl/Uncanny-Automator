<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Uncanny_Automator\Recipe\App_Trigger;
use Exception;

/**
 * Class Drip_App_Helpers
 *
 * @package Uncanny_Automator
 *
 * @property Drip_Api_Caller $api
 */
class Drip_App_Helpers extends \Uncanny_Automator\App_Integrations\App_Helpers {

	use App_V3_Route_Helpers;
	use Drip_Trigger_Fields;

	/** The Enable triggers switch. */
	const TRIGGERS_OPTION = 'automator_drip_triggers_enabled';

	/** The lists read from Drip, kept five minutes for the login and account they were read on. */
	const LISTS_KEY = 'automator_drip_lists';

	/** How long each list read from Drip is kept, in seconds. */
	const LIST_LIFETIME = 5 * MINUTE_IN_SECONDS;

	////////////////////////////////////////////////////////////
	// Route
	////////////////////////////////////////////////////////////

	/**
	 * Which Drip connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new Drip_Route();
	}

	/**
	 * The `/v2` sign-in, as the gate that deletes it once Drip is proven on
	 * `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new Drip_Local_Token( $this, $this->api );
	}

	////////////////////////////////////////////////////////////
	// Abstract method implementations
	////////////////////////////////////////////////////////////

	/**
	 * The account the settings page shows: the `/v2` sign-in's stored account while the site holds it; else the
	 * platform connection's Drip login (`login`, its label) with its default account's id, name and url, or empty
	 * ones when it has none ({@see Drip_Accounts}). The account list is read first (five minutes, the one the page
	 * shows anyway), so a platform that names its default is the answer.
	 *
	 * @return array
	 */
	public function get_account_info() {
		$credentials = $this->get_credentials();

		if ( is_array( $credentials['account'] ?? null ) ) {
			return $credentials['account'];
		}

		$connection = $this->route()->connection();
		if ( null === $connection ) {
			return array();
		}

		try {
			$this->read_list( null, 'platform_accounts' );
		} catch ( Exception $e ) {
			unset( $e );
		}

		$default = $this->accounts()->default_account( $connection->connection_id() );

		return array(
			'login' => (string) $connection->label(),
			'id'    => $default['id'] ?? '',
			'name'  => $default['name'] ?? '',
			'url'   => $default['url'] ?? '',
		);
	}

	/**
	 * A platform sign-in landed: its account list is read again, so the triggers see the accounts it reaches and a
	 * platform that names its default is heard. The sign-in decides no default here ({@see Drip_Accounts}).
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function observe_sign_in() {
		$this->forget_lists();

		if ( null === $this->route()->connection() ) {
			return;
		}

		try {
			$this->read_list( null, 'platform_accounts' );
		} catch ( Exception $e ) {
			unset( $e );
		}
	}

	/**
	 * Report a list-accounts read on `/v3` outside the pickers (the retirement's parity read), and say the default
	 * account it leaves the connection with: its id, '' for none or unknown.
	 *
	 * @since 8.3.0
	 *
	 * @param array $read What {@see Drip_Api_Caller::read_accounts()} gave.
	 *
	 * @return string
	 */
	public function observe_platform_accounts( array $read ) {
		$this->keep_accounts( $read );
		$connection = $this->route()->connection();
		$default    = null !== $connection ? $this->accounts()->default_account( $connection->connection_id() ) : null;

		return $default['id'] ?? '';
	}

	/**
	 * The accounts' record.
	 *
	 * @since 8.3.0
	 *
	 * @return Drip_Accounts
	 */
	public function accounts() {
		return new Drip_Accounts();
	}

	/**
	 * Prepare credentials for storage.
	 *
	 * Fetches account info from the API and stores it alongside the token
	 * to preserve the existing credential format: ['token' => {...}, 'account' => {...}]
	 *
	 * @param array $credentials The raw OAuth credentials.
	 *
	 * @return array The credentials with account info.
	 */
	public function prepare_credentials_for_storage( $credentials ) {

		$account = $this->api->get_account_info( $credentials );

		return array(
			'token'   => $credentials,
			'account' => $account,
		);
	}

	/**
	 * Keep the `/v2` sign-in for the actions, and owe its take-over
	 * ({@see Drip_Account_Adoption}).
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return bool
	 */
	public function store_credentials( $credentials ) {
		$result = parent::store_credentials( $credentials );
		( new Drip_Account_Adoption() )->request();
		return $result;
	}

	/**
	 * Fence the take-over before a disconnect or a refused sign-in removes
	 * the sign-in it would hand over.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function delete_credentials() {
		( new Drip_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	////////////////////////////////////////////////////////////
	// Validation helpers
	////////////////////////////////////////////////////////////

	/**
	 * Sanitize and validate an email address.
	 *
	 * @param string $email The email address to validate.
	 *
	 * @return string The sanitized email address.
	 * @throws Action_Error_Exception If the email is empty or invalid.
	 */
	public function validate_email( $email ) {

		$email = is_scalar( $email ) ? trim( (string) $email ) : '';

		if ( '' === $email ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Email is required', 'Drip', 'uncanny-automator' ) );
		}

		if ( ! filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Invalid email address', 'Drip', 'uncanny-automator' ) );
		}

		return $email;
	}

	/**
	 * The Drip account an action acts on: '' for the connection's default.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value can't be a Drip account.
	 */
	public function account_from_parsed( $parsed ) {

		$account = is_array( $parsed ) && is_scalar( $parsed['DRIP_ACCOUNT'] ?? null ) ? trim( (string) $parsed['DRIP_ACCOUNT'] ) : '';

		if ( '' !== $account && 1 !== preg_match( Drip_Adoption_Context::ACCOUNT_ID_PATTERN, $account ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s The value of the Drip account field. */
					esc_html_x( '"%s" is not a Drip account. Choose the Drip account again in the action.', 'Drip', 'uncanny-automator' ),
					esc_html( $account )
				)
			);
		}

		return $account;
	}

	/**
	 * A required value of a field, trimmed.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The field.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it is empty.
	 */
	public function required_from_parsed( $parsed, $code, $label ) {

		$value = is_array( $parsed ) && is_scalar( $parsed[ $code ] ?? null ) ? trim( (string) $parsed[ $code ] ) : '';

		if ( '' === $value ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s The field's label. */
					esc_html_x( '%s is required.', 'Drip', 'uncanny-automator' ),
					esc_html( $label )
				)
			);
		}

		return $value;
	}

	/**
	 * An amount Drip takes: a number of at least 0 with at most 4 decimals.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $value The value.
	 * @param string $label The field's label, for the message.
	 *
	 * @return float
	 * @throws Action_Error_Exception When it is not such a number.
	 */
	public function amount_from( $value, $label ) {

		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( 1 !== preg_match( '/\A\d+(\.\d{1,4})?\z/', $value ) || (float) $value > 1000000000 ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %1$s The field's label, %2$s its value. */
					esc_html_x( '%1$s must be a number of 0 or more with at most 4 decimals, not "%2$s".', 'Drip', 'uncanny-automator' ),
					esc_html( $label ),
					esc_html( $value )
				)
			);
		}

		return (float) $value;
	}

	/**
	 * A date and time Drip takes (ISO 8601), from what the field holds. A value with no offset is the site's own time
	 * (WordPress runs PHP on UTC); one with an offset keeps it.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed  $value The value.
	 * @param string $label The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it can't be read as a date.
	 */
	public function date_from( $value, $label ) {

		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		try {
			$timestamp = '' !== $value ? ( new \DateTimeImmutable( $value, wp_timezone() ) )->getTimestamp() : false;
		} catch ( \Exception $e ) {
			$timestamp = false;
		}

		if ( false === $timestamp ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %1$s The field's label, %2$s its value. */
					esc_html_x( '%1$s must be a date, not "%2$s".', 'Drip', 'uncanny-automator' ),
					esc_html( $label ),
					esc_html( $value )
				)
			);
		}

		return gmdate( 'c', $timestamp );
	}

	/**
	 * A repeater's rows, each value with its tokens replaced; rows with every
	 * cell empty left out.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $action_data The action data.
	 * @param string $code        The repeater.
	 * @param int    $recipe_id   The recipe.
	 * @param int    $user_id     The user the run executes as.
	 * @param array  $args        The run's trigger args.
	 *
	 * @return array<int, array<string, string>>
	 */
	public function repeater_rows( $action_data, $code, $recipe_id, $user_id, $args ) {

		$rows   = json_decode( (string) ( $action_data['meta'][ $code ] ?? '' ), true );
		$parsed = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$cells = array();
			foreach ( $row as $cell => $value ) {
				$cells[ $cell ] = is_scalar( $value ) ? trim( sanitize_text_field( Automator()->parse->text( (string) $value, $recipe_id, $user_id, $args ) ) ) : '';
			}
			if ( '' !== implode( '', $cells ) ) {
				$parsed[] = $cells;
			}
		}

		return $parsed;
	}

	////////////////////////////////////////////////////////////
	// Recipe UI option configs
	////////////////////////////////////////////////////////////

	/**
	 * The Drip account an action acts on: the connection's default first, so
	 * a recipe saved before the field runs as it did.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_account_option_config() {
		return array(
			'option_code'           => 'DRIP_ACCOUNT',
			'label'                 => esc_html_x( 'Drip account', 'Drip', 'uncanny-automator' ),
			'description'           => esc_html_x( 'Leave as the default account to use the account you connected.', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => false,
			'default_value'         => '',
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_load_config( 'accounts' ),
		);
	}

	/**
	 * The Drip account a trigger watches: required, since the platform watches
	 * one named account a target.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_account_trigger_config() {
		return array(
			'option_code'           => 'DRIP_ACCOUNT',
			'label'                 => esc_html_x( 'Drip account', 'Drip', 'uncanny-automator' ),
			'description'           => esc_html_x( "Events that happen before the account is watched don't run this recipe.", 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_load_config( 'accounts_strict' ),
		);
	}

	/**
	 * The tag trigger's Tag field: the chosen account's tags, "Any tag" first,
	 * or a tag typed in (Drip makes a tag the first time one is applied).
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_tag_trigger_config() {
		return array(
			'option_code'           => 'DRIP_TAG',
			'label'                 => esc_html_x( 'Tag', 'Drip', 'uncanny-automator' ),
			'description'           => esc_html_x( 'Automator\'s own "Add a tag to a subscriber" runs this trigger too.', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => true,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_parent_config( 'tags_any', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * Get email option config for action fields.
	 *
	 * @param string $option_code The option code. Default 'EMAIL'.
	 *
	 * @return array
	 */
	public function get_email_option_config( $option_code = 'EMAIL' ) {
		return array(
			'option_code'     => $option_code,
			'label'           => esc_html_x( 'Email', 'Drip', 'uncanny-automator' ),
			'input_type'      => 'email',
			'required'        => true,
			'supports_tokens' => true,
		);
	}

	/**
	 * Get tag option config for action fields: the chosen account's tags.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_tag_option_config( $option_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Tag', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => true,
			'supports_tokens'       => true,
			'options_show_id'       => false,
			'placeholder'           => esc_html_x( 'Select a tag', 'Drip', 'uncanny-automator' ),
			'remote_data'           => $this->remote_data_parent_config( 'tags', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * Get campaign option config for action fields: the chosen account's campaigns.
	 *
	 * @param bool $include_unsubscribe_all Whether "Unsubscribe from all campaigns" is offered last.
	 *
	 * @return array
	 */
	public function get_campaign_option_config( $include_unsubscribe_all = false ) {
		return array(
			'option_code'           => 'CAMPAIGN',
			'label'                 => esc_html_x( 'Campaign', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_parent_config( $include_unsubscribe_all ? 'campaigns_with_unsubscribe' : 'campaigns', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * The workflow field: the chosen account's workflows.
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The option code.
	 * @param string $status      Which workflows: `active` (start) or `all` (remove).
	 *
	 * @return array
	 */
	public function get_workflow_option_config( $option_code, $status = 'active' ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Workflow', 'Drip', 'uncanny-automator' ),
			'input_type'            => 'select',
			'options'               => array(),
			'required'              => true,
			'supports_custom_value' => true,
			'supports_tokens'       => true,
			'options_show_id'       => false,
			'remote_data'           => $this->remote_data_parent_config( 'all' === $status ? 'workflows_all' : 'workflows_strict', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	/**
	 * The custom fields repeater of "Create or update a subscriber": the
	 * chosen account's fields.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_custom_fields_repeater_config() {
		return array(
			'option_code'       => 'FIELDS',
			'label'             => esc_html_x( 'Fields', 'Drip', 'uncanny-automator' ),
			'input_type'        => 'repeater',
			'relevant_tokens'   => array(),
			'fields'            => array(),
			'add_row_button'    => esc_html_x( 'Add field', 'Drip', 'uncanny-automator' ),
			'remove_row_button' => esc_html_x( 'Remove field', 'Drip', 'uncanny-automator' ),
			'hide_actions'      => false,
			'remote_data'       => $this->remote_data_parent_config( 'custom_fields', array( 'DRIP_ACCOUNT' ) ),
		);
	}

	////////////////////////////////////////////////////////////
	// Remote data
	////////////////////////////////////////////////////////////

	/**
	 * The accounts an action may act on: the connection's default first.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_accounts( $request ): array {
		try {
			$options = array(
				array(
					'text'  => esc_html_x( 'Default account', 'Drip', 'uncanny-automator' ),
					'value' => '',
				),
			);

			$options = array_merge( $options, $this->account_options( $request ) );
			// An account the action saved, and the list no longer holds, stays offered: saving the action again keeps it.
			$saved = $this->saved_option( $request, 'DRIP_ACCOUNT', array_column( $options, 'value' ) );
			if ( null !== $saved ) {
				$options[] = $saved;
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The accounts a trigger may watch; one a trigger saved, and the list no
	 * longer holds, stays offered under its saved name.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_accounts_strict( $request ): array {
		try {
			$options = $this->account_options( $request, 'platform_accounts' );
			$saved   = $this->saved_option( $request, 'DRIP_ACCOUNT', array_column( $options, 'value' ) );
			if ( null !== $saved ) {
				$options[] = $saved;
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's tags.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tags( $request ): array {
		try {
			return $this->remote_data_success( Drip_Api_Caller::tag_options( $this->read_list( $request, 'tags' ) ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's tags, with "Any tag" first, for the tag trigger.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tags_any( $request ): array {
		try {
			$options = array(
				array(
					'text'  => esc_html_x( 'Any tag', 'Drip', 'uncanny-automator' ),
					'value' => '-1',
				),
			);

			// The trigger watches through the platform, so its tags are the platform's, whichever route the actions take.
			return $this->remote_data_success( array_merge( $options, Drip_Api_Caller::tag_options( $this->read_list( $request, 'platform_tags' ) ) ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's campaigns.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_campaigns( $request ): array {
		try {
			return $this->remote_data_success( Drip_Api_Caller::campaign_options( $this->read_list( $request, 'campaigns' ) ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's campaigns, then "Unsubscribe from all campaigns".
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_campaigns_with_unsubscribe( $request ): array {
		try {
			$options   = Drip_Api_Caller::campaign_options( $this->read_list( $request, 'campaigns' ) );
			$options[] = array(
				'text'  => esc_html_x( 'Unsubscribe from all campaigns', 'Drip', 'uncanny-automator' ),
				'value' => 'unsubscribe_from_all',
			);

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The chosen account's active workflows, which can take a subscriber.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_workflows_strict( $request ): array {
		return $this->workflow_options( $request, 'active' );
	}

	/**
	 * Every workflow of the chosen account, so a subscriber can be taken out of a paused one.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_workflows_all( $request ): array {
		return $this->workflow_options( $request, 'all' );
	}

	/**
	 * The custom fields repeater's row: the default fields and the chosen account's custom fields.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_custom_fields( $request ): array {
		try {
			$options = Drip_Api_Caller::field_options( $this->read_list( $request, 'custom_fields' ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'field_properties' );
		}

		$fields = array(
			array(
				'option_code'     => 'FIELD_NAME',
				'label'           => esc_html_x( 'Field', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'select',
				'supports_tokens' => false,
				'required'        => true,
				'read_only'       => false,
				'options_show_id' => false,
				'options'         => $options,
				'placeholder'     => esc_html_x( 'Select a field', 'Drip', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'FIELD_VALUE',
				'label'           => esc_html_x( 'Value', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'supports_tokens' => true,
				'required'        => false,
				'read_only'       => false,
			),
		);

		return $this->remote_data_success( array( 'fields' => $fields ), 'field_properties' );
	}

	/**
	 * The accounts the login reaches, as options.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string                                                                         $kind    accounts (the actions' route) or platform_accounts (the triggers').
	 *
	 * @return array
	 * @throws Exception When Drip can't be read.
	 */
	private function account_options( $request, $kind = 'accounts' ) {
		$options = array();
		foreach ( $this->read_list( $request, $kind ) as $account ) {
			$options[] = array(
				'text'  => $account['name'],
				'value' => $account['id'],
			);
		}

		return $options;
	}

	/**
	 * Workflows as options, or the error.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string                                                                         $status  active or all.
	 *
	 * @return array
	 */
	private function workflow_options( $request, $status ) {
		try {
			$options = array();
			foreach ( $this->read_list( $request, 'workflows_' . $status ) as $workflow ) {
				$id = is_scalar( $workflow['id'] ?? null ) ? (string) $workflow['id'] : '';
				if ( '' === $id ) {
					continue;
				}
				$options[] = array(
					'text'  => is_string( $workflow['name'] ?? null ) && '' !== $workflow['name'] ? $workflow['name'] : $id,
					'value' => $id,
				);
			}

			return $this->remote_data_success( $options );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}
	}

	/**
	 * The transient Drip's lists are kept in: every trip empties it (the
	 * connection changed, a Drip event was delivered, a call was refused for
	 * the account).
	 *
	 * @since 8.3.0
	 *
	 * @return array<int, string>
	 */
	public function get_picker_cache_transients() {
		return array( self::LISTS_KEY );
	}

	/**
	 * A list Drip gives for the account the request's form names: kept five
	 * minutes for the login and account it was read on, and read again when
	 * the person asks for a refresh. An empty list is never kept: a picker
	 * would show "No results found" until the five minutes ran out.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string                                                                         $kind    accounts, tags, campaigns, custom_fields, workflows_active, workflows_all, or platform_accounts / platform_tags / platform_campaigns / platform_custom_field_identifiers (always `/v3`).
	 *
	 * @return array
	 * @throws Exception When Drip can't be read.
	 */
	public function read_list( $request, $kind ) {
		// A `platform_` list is read on `/v3` whichever route the actions take; on `/v3` it is the actions' list, read once.
		if ( 0 === strpos( $kind, 'platform_' ) && $this->route()->uses_v3() ) {
			$kind = substr( $kind, strlen( 'platform_' ) );
		}

		$account = in_array( $kind, array( 'accounts', 'platform_accounts' ), true ) || null === $request ? '' : trim( (string) $request->get_field_value( 'DRIP_ACCOUNT' ) );
		$key     = $this->list_owner( 0 === strpos( $kind, 'platform_' ) ) . '|' . $account . '|' . $kind;
		$cached  = get_transient( self::LISTS_KEY );
		$cached  = is_array( $cached ) ? $cached : array();
		$refresh = null !== $request && 'refresh-button' === $request->get_context();

		$entry = $cached[ $key ] ?? null;
		if ( ! $refresh && is_array( $entry ) && is_array( $entry['list'] ?? null ) && time() - (int) ( $entry['read_at'] ?? 0 ) < self::LIST_LIFETIME ) {
			return $entry['list'];
		}

		$list = $this->read_from_drip( $kind, $account );

		unset( $cached[ $key ] );

		if ( ! empty( $list ) ) {
			$cached[ $key ] = array(
				'read_at' => time(),
				'list'    => $list,
			);
		}

		set_transient( self::LISTS_KEY, $this->unexpired_lists( $cached ), self::LIST_LIFETIME );

		return $list;
	}

	/**
	 * The lists still within their own five minutes: each list expires on its own, so reading one never keeps another.
	 *
	 * @since 8.3.0
	 *
	 * @param array $cached The lists, by key.
	 *
	 * @return array
	 */
	private function unexpired_lists( array $cached ) {
		$now = time();

		return array_filter(
			$cached,
			static function ( $entry ) use ( $now ) {
				return is_array( $entry ) && $now - (int) ( $entry['read_at'] ?? 0 ) < self::LIST_LIFETIME;
			}
		);
	}

	/**
	 * Forget the lists read from Drip: they belong to a login that changed.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function forget_lists() {
		delete_transient( self::LISTS_KEY );
	}

	/**
	 * One list, read from Drip.
	 *
	 * @param string $kind    The list.
	 * @param string $account The Drip account; '' for the connection's default.
	 *
	 * @return array
	 * @throws Exception When Drip can't be read.
	 */
	private function read_from_drip( $kind, $account ) {
		switch ( $kind ) {
			case 'accounts':
				if ( ! $this->route()->uses_v3() ) {
					return $this->api->get_accounts();
				}
				$read = $this->api->read_accounts();
				$this->keep_accounts( $read );
				return $read['accounts'];
			case 'platform_accounts':
				return $this->read_platform_accounts();
			case 'platform_tags':
			case 'platform_campaigns':
			case 'platform_custom_field_identifiers':
				$read = 'read_' . substr( $kind, strlen( 'platform_' ) );

				return null === $this->route()->connection() ? array() : $this->api->on_route(
					true,
					static function ( $api ) use ( $account, $read ) {
						return $api->$read( $account );
					}
				);
			case 'tags':
				return $this->api->read_tags( $account );
			case 'campaigns':
				return $this->api->read_campaigns( $account );
			case 'custom_fields':
				return $this->api->read_custom_fields( $account );
			case 'custom_field_identifiers':
				return $this->api->read_custom_field_identifiers( $account );
			case 'workflows_all':
				return $this->api->read_workflows( $account, 'all' );
			default:
				return $this->api->read_workflows( $account, 'active' );
		}
	}

	/**
	 * The accounts the platform connection reaches, read on `/v3` whichever route the actions take (the
	 * `automator_drip_v3_actions` off-switch moves only the actions): triggers watch through the platform, so the
	 * accounts a trigger may pick, and the list the watched targets are checked against, are the platform's. A site
	 * with no platform connection has none.
	 *
	 * @since 8.3.0
	 *
	 * @return array[]
	 * @throws Exception When Drip can't be read.
	 */
	private function read_platform_accounts() {
		if ( null === $this->route()->connection() ) {
			return array();
		}

		$read = $this->api->on_route(
			true,
			static function ( $api ) {
				return $api->read_accounts();
			}
		);
		$this->keep_accounts( $read );

		return $read['accounts'];
	}

	/**
	 * Which sign-in a list was read through: the platform connection, else the `/v2` account.
	 *
	 * @param bool $platform Whether the list is always read on the platform connection.
	 *
	 * @return string
	 */
	private function list_owner( $platform = false ) {
		if ( $platform || $this->route()->uses_v3() ) {
			$connection = $this->route()->connection();

			return 'v3:' . ( null !== $connection ? $connection->connection_id() : '' );
		}

		return 'v2:' . Drip_Adoption_Context::account_id( $this->get_credentials() );
	}

	/**
	 * The value the item being edited saved in `$field`, when the list doesn't hold it, under its saved name.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request|null $request The remote-data request.
	 * @param string                                                                         $field   The field.
	 * @param string[]                                                                       $listed  The values already offered.
	 *
	 * @return array{text: string, value: string}|null
	 */
	private function saved_option( $request, $field, array $listed ) {
		$item = null !== $request ? $request->get_item_id() : 0;
		if ( 0 === $item ) {
			return null;
		}

		$id = (string) get_post_meta( $item, $field, true );
		if ( '' === $id || in_array( $id, $listed, true ) ) {
			return null;
		}

		$name = sanitize_text_field( (string) get_post_meta( $item, $field . '_readable', true ) );

		return array(
			'text'  => '' !== $name ? $name : $id,
			'value' => $id,
		);
	}

	////////////////////////////////////////////////////////////
	// Triggers
	////////////////////////////////////////////////////////////

	/**
	 * Whether Drip's triggers run: the platform reports configured targets for
	 * `drip`, and the site turned on Enable triggers on the Drip settings page.
	 * The switch is stored as 'on'/'off' as well as booleans, as App_Webhooks
	 * stores it.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'drip' )
			&& filter_var( automator_get_option( self::TRIGGERS_OPTION, false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The accounts the platform connection reaches, as it last listed them,
	 * or null while the site holds no list for this connection. Read from
	 * what the site kept, never from Drip: this runs on cron.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, true>|null
	 */
	public function reachable_accounts() {
		$connection = $this->route()->connection();
		$ids        = null !== $connection ? $this->accounts()->reachable( $connection->connection_id() ) : null;

		return null === $ids ? null : array_fill_keys( $ids, true );
	}

	/**
	 * Report a list the platform connection gave (callers pass only a list read on `/v3`); a change in the accounts
	 * the triggers may watch sends the watched accounts again.
	 *
	 * @param array $read What {@see Drip_Api_Caller::read_accounts()} gave.
	 *
	 * @return void
	 */
	private function keep_accounts( array $read ) {
		$connection = $this->route()->connection();
		if ( null === $connection ) {
			return;
		}

		if ( $this->accounts()->observe_list( $connection->connection_id(), $read ) ) {
			( new Drip_Trigger_Intent() )->on_recipe_changed();
		}
	}

	/**
	 * Whether the tag applied is the one the trigger names, picked or typed in, ignoring case; "Any tag" (-1) matches
	 * every tag.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function tag_matches( $trigger, $event ) {
		$meta   = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$wanted = is_scalar( $meta['DRIP_TAG'] ?? null ) ? trim( (string) $meta['DRIP_TAG'] ) : '';
		$tag    = is_string( $event['tag'] ?? null ) ? trim( $event['tag'] ) : '';

		// A tag typed into the field is saved beside it; the field itself holds the custom-value marker.
		if ( 'automator_custom_value' === $wanted ) {
			$wanted = is_scalar( $meta['DRIP_TAG_custom'] ?? null ) ? trim( (string) $meta['DRIP_TAG_custom'] ) : '';
		}

		if ( '' === $tag ) {
			return false;
		}

		return '-1' === $wanted || 0 === strcasecmp( $wanted, $tag );
	}

	/**
	 * Whether the clicked link contains the text the trigger names, ignoring case; empty matches every link.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function link_matches( $trigger, $event ) {
		$wanted = is_scalar( $trigger['meta']['DRIP_LINK'] ?? null ) ? trim( (string) $trigger['meta']['DRIP_LINK'] ) : '';
		$url    = is_string( $event['url'] ?? null ) ? $event['url'] : '';

		return '' !== $url && ( '' === $wanted || false !== stripos( $url, $wanted ) );
	}

	/**
	 * Whether an event is of the account the trigger watches.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	public function event_in_account( $trigger, $event ) {
		$account = is_scalar( $trigger['meta']['DRIP_ACCOUNT'] ?? null ) ? (string) $trigger['meta']['DRIP_ACCOUNT'] : '';

		return '' !== $account && is_scalar( $event['account_id'] ?? null ) && (string) $event['account_id'] === $account;
	}

	/**
	 * The key a run's credit charge carries, so a redelivered event is charged once.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $event_id   The platform's event id.
	 * @param mixed $recipe_id  The recipe.
	 * @param mixed $trigger_id The trigger.
	 *
	 * @return string|null
	 */
	public function event_charge_key( $event_id, $recipe_id, $trigger_id ) {
		return App_Trigger::platform_event_charge_key( $event_id, $recipe_id, $trigger_id );
	}

	/**
	 * A time Drip gives (RFC 3339), in the site's date and time format and
	 * time zone; '' when there is none, and the value as it is when it can't
	 * be read as a time.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $value The time.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );
		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	////////////////////////////////////////////////////////////
	// Released AJAX pickers, kept for a recipe page opened before the update
	////////////////////////////////////////////////////////////

	/**
	 * @deprecated <version> Backward-compat shim for a recipe page opened before the update (wp_ajax_automator_drip_get_tags_options). Remove after 2027-06.
	 *
	 * @return void
	 */
	public function get_tags_options_ajax() {
		Automator()->utilities->verify_nonce();
		$this->ajax_success( $this->legacy_options( 'tags' ) );
	}

	/**
	 * @deprecated <version> Backward-compat shim for a recipe page opened before the update (wp_ajax_automator_drip_get_campaigns_options). Remove after 2027-06.
	 *
	 * @return void
	 */
	public function get_campaigns_options_ajax() {
		Automator()->utilities->verify_nonce();
		$this->ajax_success( $this->legacy_options( 'campaigns' ) );
	}

	/**
	 * @deprecated <version> Backward-compat shim for a recipe page opened before the update (wp_ajax_automator_drip_get_campaigns_with_unsubscribe_options). Remove after 2027-06.
	 *
	 * @return void
	 */
	public function get_campaigns_with_unsubscribe_options_ajax() {
		Automator()->utilities->verify_nonce();
		$options   = $this->legacy_options( 'campaigns' );
		$options[] = array(
			'text'  => esc_html_x( 'Unsubscribe from all campaigns', 'Drip', 'uncanny-automator' ),
			'value' => 'unsubscribe_from_all',
		);
		$this->ajax_success( $options );
	}

	/**
	 * @deprecated <version> Backward-compat shim for a recipe page opened before the update (wp_ajax_automator_drip_custom_fields_handler). Remove after 2027-06.
	 *
	 * @return void
	 */
	public function get_custom_fields_handler_ajax() {
		Automator()->utilities->verify_nonce();

		$fields = array(
			array(
				'option_code'     => 'FIELD_NAME',
				'label'           => esc_html_x( 'Field', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'select',
				'supports_tokens' => false,
				'required'        => true,
				'read_only'       => false,
				'options_show_id' => false,
				'options'         => $this->legacy_options( 'custom_fields' ),
				'placeholder'     => esc_html_x( 'Select a field', 'Drip', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'FIELD_VALUE',
				'label'           => esc_html_x( 'Value', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'supports_tokens' => true,
				'required'        => false,
				'read_only'       => false,
			),
		);

		$this->ajax_success( array( 'fields' => $fields ), 'field_properties' );
	}

	/**
	 * A released picker's options, from the default account, as the page opened before the update asks for them; a
	 * refresh reads Drip again, and a list Drip can't give is empty, as the released pickers showed it.
	 *
	 * @deprecated <version> Remove with the shims above, after 2027-06.
	 *
	 * @param string $kind tags, campaigns or custom_fields.
	 *
	 * @return array
	 */
	private function legacy_options( $kind ) {
		if ( $this->is_ajax_refresh() ) {
			$this->forget_lists();
		}

		try {
			$list = $this->read_list( null, $kind );
		} catch ( Exception $e ) {
			return array();
		}

		if ( 'tags' === $kind ) {
			return Drip_Api_Caller::tag_options( $list );
		}

		return 'campaigns' === $kind ? Drip_Api_Caller::campaign_options( $list ) : Drip_Api_Caller::field_options( $list );
	}
}
