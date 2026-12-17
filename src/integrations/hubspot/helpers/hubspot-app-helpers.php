<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\App_Local_Token;
use Uncanny_Automator\App_Integrations\App_V3_Route;
use Uncanny_Automator\App_Integrations\App_V3_Route_Helpers;
use Exception;

/**
 * Class HubSpot_App_Helpers
 *
 * @package Uncanny_Automator
 *
 * @property HubSpot_Api_Caller $api
 */
class HubSpot_App_Helpers extends App_Helpers {

	use App_V3_Route_Helpers;

	/** The Enable triggers switch. */
	const TRIGGERS_OPTION = 'automator_hubspot_triggers_enabled';

	////////////////////////////////////////////////////////////
	// Route
	////////////////////////////////////////////////////////////

	/**
	 * Which HubSpot connection the site holds, and where its calls go.
	 *
	 * @since 8.3.0
	 *
	 * @return App_V3_Route
	 */
	protected function new_route(): App_V3_Route {
		return new HubSpot_Route();
	}

	/**
	 * The `/v2` sign-in's reference, as the gate that deletes it once HubSpot is proven on `/v3` sees it.
	 *
	 * @since 8.3.0
	 *
	 * @return App_Local_Token
	 */
	protected function new_local_token(): App_Local_Token {
		return new HubSpot_Local_Token( $this, $this->api );
	}

	////////////////////////////////////////////////////////////
	// Account
	////////////////////////////////////////////////////////////

	/**
	 * The account the settings page shows: what the `/v2` sign-in stored (`user`, `hub_domain`); with none, HubSpot's
	 * word on the platform connection's token, read once and kept. A platform sign-in stores nothing of the kind.
	 *
	 * @since 8.3.0
	 *
	 * @return array
	 */
	public function get_account_info() {
		$stored = parent::get_account_info();
		if ( is_array( $stored ) && array() !== $stored ) {
			return $stored;
		}

		if ( null === $this->route()->connection() || ! $this->api instanceof HubSpot_Api_Caller ) {
			return array();
		}

		try {
			$read = $this->api->read_account_info();
		} catch ( Exception $e ) {
			return array();
		}

		$info = array(
			'user'       => is_string( $read['user'] ?? null ) ? $read['user'] : '',
			'hub_domain' => is_string( $read['hub_domain'] ?? null ) ? $read['hub_domain'] : '',
		);
		$this->store_account_info( $info );

		return $info;
	}

	/**
	 * The portal the platform connection is for: its `external_user_id`, as the platform's account key (digits, no
	 * leading zero); '' while connection sync hasn't brought it.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Infrastructure\Connections\Connection|null $connection The connection; the route's by default.
	 *
	 * @return string
	 */
	public function portal_of_connection( $connection = null ) {
		$connection = $connection ?? $this->route()->connection();
		if ( null === $connection ) {
			return '';
		}

		$id = $connection->metadata()['external_user_id'] ?? null;

		return HubSpot_Adoption_Context::portal_id( array( 'hubspot_id' => is_scalar( $id ) ? (string) $id : '' ) );
	}

	/**
	 * Keep the `/v2` sign-in's reference for the actions, and owe its take-over ({@see HubSpot_Account_Adoption}).
	 *
	 * @since 8.3.0
	 *
	 * @param array $credentials The credentials.
	 *
	 * @return bool
	 */
	public function store_credentials( $credentials ) {
		$result = parent::store_credentials( $credentials );
		( new HubSpot_Account_Adoption() )->request();
		return $result;
	}

	/**
	 * Fence the take-over before a disconnect or a refused sign-in removes the reference it would hand over.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public function delete_credentials() {
		( new HubSpot_Account_Adoption() )->before_credentials_removed();
		return parent::delete_credentials();
	}

	////////////////////////////////////////////////////////////
	// Triggers
	////////////////////////////////////////////////////////////

	/**
	 * Whether a delivered event came on the connection the site uses now: its hook's third argument, the delivery's
	 * outer `connection_id`. The fanout checks it when the event is dispatched; a trigger checks it again when it
	 * validates, so an event queued for a login the site has since replaced runs no recipe and fills no token.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function delivered_on_the_connection_in_use( $hook_args ) {
		$delivered = is_array( $hook_args ) && is_string( $hook_args[2] ?? null ) ? $hook_args[2] : '';
		if ( '' === $delivered ) {
			return false;
		}

		$in_use = $this->route()->connection();

		return null !== $in_use && $delivered === $in_use->connection_id();
	}

	/**
	 * A time HubSpot gives (RFC 3339), in the site's date and time format and time zone; '' when there is none, and the
	 * value as it is when it can't be read as a time.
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
	// Recipe UI helper methods
	////////////////////////////////////////////////////////////

	/**
	 * Get HubSpot static lists.
	 *
	 * @param bool $refresh Whether to force refresh from API.
	 *
	 * @return array
	 */
	private function get_lists( $refresh = false ) {

		$option_key  = $this->get_option_key( 'lists' );
		$cached_data = $this->get_app_option( $option_key );
		$lists       = $cached_data['data'];

		// Fetch from API if refreshing or no cached data.
		if ( $refresh || $cached_data['refresh'] || empty( $lists ) ) {

			try {
				$response = $this->api->api_request( 'get_lists' );
				$lists    = array();

				foreach ( $response['data']['lists'] as $list ) {

					if ( 'STATIC' !== $list['listType'] ) {
						continue;
					}

					$lists[] = array(
						'value' => $list['listId'],
						'text'  => $list['name'],
					);
				}

				// Cache the results (without placeholder).
				if ( ! empty( $lists ) ) {
					$this->save_app_option( $option_key, $lists );
				}
			} catch ( Exception $e ) {
				return array(
					array(
						'value' => '',
						'text'  => $e->getMessage(),
					),
				);
			}
		}

		// Prepend placeholder option.
		$options = $lists;
		array_unshift(
			$options,
			array(
				'value' => '',
				'text'  => esc_html_x( 'Select a segment', 'HubSpot', 'uncanny-automator' ),
			)
		);

		return $options;
	}

	////////////////////////////////////////////////////////////
	// Recipe UI AJAX handlers
	////////////////////////////////////////////////////////////

	/**
	 * Get segment options via AJAX.
	 *
	 * @return void
	 */
	public function get_list_options_ajax() {
		Automator()->utilities->verify_nonce();

		$options = apply_filters(
			'automator_hubspot_options_get_lists',
			$this->get_lists( $this->is_ajax_refresh() )
		);

		$this->ajax_success( $options );
	}

	/**
	 * Unified AJAX handler for field options.
	 *
	 * Determines the field type from $_POST['field_id'] and returns appropriate data:
	 * - CONTACT_FIELDS: Returns transposed repeater fields for contact info
	 * - CUSTOM_FIELDS: Returns transposed repeater fields for custom fields
	 * - FIELD_NAME: Returns dropdown options for additional fields
	 *
	 * @return void
	 */
	public function get_fields_ajax() {
		Automator()->utilities->verify_nonce();

		$field_id   = automator_filter_input( 'field_id', INPUT_POST );
		$group_id   = automator_filter_input( 'group_id', INPUT_POST );
		$all_fields = $this->get_cached_fields( $this->is_ajax_refresh() );
		$fields     = array();

		switch ( $field_id ) {
			case 'CONTACT_FIELDS':
				$fields = HubSpot_Field_Utils::filter_contact_fields( $all_fields );
				// Exclude fields auto-populated by the action.
				if ( 'HUBSPOT_ADD_USER_META' === $group_id ) {
					$fields = HubSpot_Field_Utils::exclude_fields( $fields, array( 'firstname', 'lastname' ) );
				}
				break;

			case 'CUSTOM_FIELDS':
				$fields = HubSpot_Field_Utils::filter_custom_fields( $all_fields );
				break;

			default:
				$this->ajax_error( esc_html_x( 'Invalid field_id', 'HubSpot', 'uncanny-automator' ) );
		}

		$this->ajax_success( array( 'fields' => $fields ), 'field_properties' );
	}

	/**
	 * Get cached fields, refreshing from API if needed.
	 *
	 * Returns UI-formatted field data for repeater configuration.
	 *
	 * @param bool $refresh Whether to force refresh from API.
	 *
	 * @return array The cached field configurations.
	 */
	public function get_cached_fields( $refresh = false ) {

		$option_key  = $this->get_option_key( 'fields' );
		$cached_data = $this->get_app_option( $option_key );
		$fields      = $cached_data['data'];

		// Return cached fields if available and not expired.
		if ( ! $refresh && ! $cached_data['refresh'] && ! empty( $fields ) ) {
			return $fields;
		}

		// Fetch from API and cache.
		try {
			$response = $this->api->api_request( 'get_fields' );
			$fields   = HubSpot_Field_Utils::generate_repeater_fields( $response['data'] );

			// Cache the generated fields (all fields, not filtered).
			if ( ! empty( $fields ) ) {
				$this->save_app_option( $option_key, $fields );
			}

			return $fields;
		} catch ( Exception $e ) {
			return $fields;
		}
	}

	////////////////////////////////////////////////////////////
	// Triggers found by a timed read
	////////////////////////////////////////////////////////////

	/**
	 * Each updated event's picker: the remote-data segment and the object the platform lists the properties of.
	 */
	const PROPERTY_PICKERS = array(
		'contact.updated' => array( 'contact_properties', 'contacts' ),
		'company.updated' => array( 'company_properties', 'companies' ),
		'deal.updated'    => array( 'deal_properties', 'deals' ),
	);

	/**
	 * An updated trigger's field: the properties it watches, picked from the object's properties (`list-fields`). The
	 * most it may name is the listing's `properties_per_target`, stated when known.
	 *
	 * @since 8.3.0
	 *
	 * @param string $event_type  The trigger's event: `contact.updated`, `company.updated` or `deal.updated`.
	 * @param string $option_code The trigger's meta.
	 *
	 * @return array
	 */
	public function watched_properties_field( $event_type, $option_code ) {
		$most = HubSpot_Timed_Watch::most_properties();
		$help = null === $most
			? esc_html_x( 'A change made before the trigger is watched does not run this recipe.', 'HubSpot', 'uncanny-automator' )
			/* translators: %d: The most properties one trigger may watch. */
			: sprintf( esc_html_x( 'Up to %d properties. A change made before the trigger is watched does not run this recipe.', 'HubSpot', 'uncanny-automator' ), $most );

		return array(
			'option_code'              => $option_code,
			'label'                    => esc_html_x( 'Property', 'HubSpot', 'uncanny-automator' ),
			'description'              => $help,
			'input_type'               => 'select',
			'supports_multiple_values' => true,
			'supports_custom_value'    => false,
			'supports_tokens'          => false,
			'required'                 => true,
			'options'                  => array(),
			'relevant_tokens'          => array(),
			'remote_data'              => $this->remote_data_load_config( self::PROPERTY_PICKERS[ $event_type ][0] ?? 'contact_properties' ),
		);
	}

	/**
	 * The form trigger's field: the form it watches, picked from the account's forms (`list-forms`). Reading forms
	 * needs HubSpot's optional forms permission, which the field says.
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_code The trigger's meta.
	 *
	 * @return array
	 */
	public function watched_form_field( $option_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Form', 'HubSpot', 'uncanny-automator' ),
			'description'           => esc_html_x( "Reading forms needs HubSpot's forms permission: if this connection was made without it, reconnect HubSpot and allow it.", 'HubSpot', 'uncanny-automator' ),
			'input_type'            => 'select',
			'supports_custom_value' => false,
			'supports_tokens'       => false,
			'required'              => true,
			'options'               => array(),
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_load_config( 'forms' ),
		);
	}

	/**
	 * The contact properties an updated trigger may watch.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_contact_properties( $request ) {
		return $this->property_options( 'contacts', 'HUBSPOT_CONTACT_PROPERTIES', $request );
	}

	/**
	 * The company properties an updated trigger may watch.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_company_properties( $request ) {
		return $this->property_options( 'companies', 'HUBSPOT_COMPANY_PROPERTIES', $request );
	}

	/**
	 * The deal properties an updated trigger may watch.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_deal_properties( $request ) {
		return $this->property_options( 'deals', 'HUBSPOT_DEAL_PROPERTIES', $request );
	}

	/**
	 * The account's forms a form trigger may watch, every page of `list-forms`, by name. A form the trigger saved, and
	 * the list no longer holds, stays offered under its saved name.
	 *
	 * @since 8.3.0
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_forms( $request ) {
		$options = array();
		$after   = '';
		$read    = array();

		try {
			do {
				$read[ $after ] = true;
				$page           = $this->api->list_forms( $after );
				$data           = is_array( $page['data'] ?? null ) ? $page['data'] : array();

				foreach ( is_array( $data['forms'] ?? null ) ? $data['forms'] : array() as $form ) {
					$id = is_array( $form ) ? HubSpot_Timed_Watch::form_id( $form['id'] ?? null ) : '';
					if ( '' === $id ) {
						continue;
					}
					$name           = is_string( $form['name'] ?? null ) && '' !== trim( $form['name'] ) ? trim( $form['name'] ) : $id;
					$options[ $id ] = array(
						'value' => $id,
						'text'  => $name,
					);
				}

				$after = is_string( $data['after'] ?? null ) ? $data['after'] : '';
				// A cursor already read would read the same pages again.
			} while ( '' !== $after && ! isset( $read[ $after ] ) );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $this->picker_refusal( $e ) );
		}

		uasort(
			$options,
			static function ( $a, $b ) {
				return strcasecmp( $a['text'], $b['text'] );
			}
		);

		$item  = null !== $request ? $request->get_item_id() : 0;
		$saved = 0 < $item ? HubSpot_Timed_Watch::form_id( get_post_meta( $item, 'HUBSPOT_FORM', true ) ) : '';
		if ( '' !== $saved && ! isset( $options[ $saved ] ) ) {
			$name              = sanitize_text_field( (string) get_post_meta( $item, 'HUBSPOT_FORM_readable', true ) );
			$options[ $saved ] = array(
				'value' => $saved,
				'text'  => '' !== $name ? $name : $saved,
			);
		}

		return $this->remote_data_success( array_values( $options ) );
	}

	/**
	 * A form's fields (`list-form-fields`), for the form trigger's tokens (HubSpot_Form_Fields).
	 *
	 * @since 8.3.0
	 *
	 * @param string $form_id The form's GUID.
	 *
	 * @return array
	 * @throws Exception When the platform refuses the read or cannot be reached.
	 */
	public function read_form_fields( $form_id ) {
		return $this->api->list_form_fields( $form_id );
	}

	/**
	 * Remember the labels a read of a form's fields gave, in the core label store, for the connection it was read
	 * through: every form trigger on that form names its field tokens by them.
	 *
	 * @since 8.3.0
	 *
	 * @param string $form_id The form's GUID.
	 * @param array  $fields  The fields, each with its `name` and `label`.
	 *
	 * @return void
	 */
	public function remember_form_field_labels( $form_id, array $fields ) {
		$labels = array();
		foreach ( $fields as $field ) {
			if ( is_array( $field ) && is_string( $field['name'] ?? null ) && is_string( $field['label'] ?? null ) ) {
				$labels[ $field['name'] ] = $field['label'];
			}
		}

		\Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->remember( $this->get_platform_slug(), $this->label_connection_id(), 'form:' . $form_id, $labels );
	}

	/**
	 * A form's field labels as the last read of its fields gave them, by field name; none before one.
	 *
	 * @since 8.3.0
	 *
	 * @param string $form_id The form's GUID.
	 *
	 * @return array<string, string>
	 */
	public function form_field_labels( $form_id ) {
		if ( '' === (string) $form_id ) {
			return array();
		}

		return \Uncanny_Automator\App\Infrastructure\automator_vendor_field_labels()->labels( $this->get_platform_slug(), $this->label_connection_id(), 'form:' . $form_id );
	}

	/**
	 * An object's properties for a picker: each by label with its internal name, read-only ones included, since a
	 * change of one still runs a recipe. One the trigger saved, and the list no longer holds, stays offered.
	 *
	 * @param string $crm_object  `contacts`, `companies` or `deals`.
	 * @param string $option_code The trigger's field.
	 * @param mixed  $request     The remote-data request.
	 *
	 * @return array
	 */
	private function property_options( $crm_object, $option_code, $request ) {
		try {
			$response = $this->api->list_object_properties( $crm_object );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $this->picker_refusal( $e ) );
		}

		$options = array();
		foreach ( is_array( $response['data'] ?? null ) ? $response['data'] : array() as $field ) {
			$name = is_array( $field ) && is_string( $field['name'] ?? null ) ? $field['name'] : '';
			if ( 1 !== preg_match( HubSpot_Timed_Watch::PROPERTY_PATTERN, $name ) ) {
				continue;
			}
			$label            = is_string( $field['label'] ?? null ) && '' !== trim( $field['label'] ) ? trim( $field['label'] ) : $name;
			$options[ $name ] = array(
				'value' => $name,
				'text'  => $label . ' (' . $name . ')',
			);
		}
		uasort(
			$options,
			static function ( $a, $b ) {
				return strcasecmp( $a['text'], $b['text'] );
			}
		);

		$item  = null !== $request ? $request->get_item_id() : 0;
		$saved = 0 < $item ? HubSpot_Timed_Watch::properties( get_post_meta( $item, $option_code, true ) )['names'] : array();
		foreach ( $saved as $name ) {
			if ( ! isset( $options[ $name ] ) ) {
				$options[ $name ] = array(
					'value' => $name,
					'text'  => $name,
				);
			}
		}

		return $this->remote_data_success( array_values( $options ) );
	}

	/**
	 * What a picker says when its read is refused. A connection whose grant lacks the permission the read needs is
	 * answered `403 UNAUTHORIZED` with `error.reason` `hubspot_scope_missing`: this picker isn't available for this
	 * connection, so it shows the platform's sentence as it sent it, and where to reconnect. Every other refusal shows
	 * the shared caller's sentence.
	 *
	 * @param Exception $e The refusal.
	 *
	 * @return string
	 */
	private function picker_refusal( Exception $e ) {
		for ( $cause = $e; null !== $cause; $cause = $cause->getPrevious() ) {
			if ( $cause instanceof Platform_Error_Exception && 'UNAUTHORIZED' === $cause->failure()->type() && 'hubspot_scope_missing' === $cause->failure()->reason() && '' !== $cause->failure()->message() ) {
				return sprintf(
					/* translators: 1: The platform's sentence. 2: The HubSpot settings page's address. */
					esc_html_x( '%1$s Reconnect HubSpot on its settings page: %2$s', 'HubSpot', 'uncanny-automator' ),
					esc_html( $cause->failure()->message() ),
					esc_url( $this->get_settings_page_url() )
				);
			}
		}

		return $e->getMessage();
	}

	////////////////////////////////////////////////////////////
	// Recipe UI option configs
	////////////////////////////////////////////////////////////

	/**
	 * Get segment select option config.
	 *
	 * @param string $option_code The option code.
	 * @return array
	 */
	public function get_list_option_config( $option_code ) {
		return array(
			'option_code'           => $option_code,
			'label'                 => esc_html_x( 'Segment', 'HubSpot', 'uncanny-automator' ),
			'input_type'            => 'select',
			'supports_tokens'       => false,
			'supports_custom_value' => false,
			'required'              => true,
			'options'               => array(),
			'ajax'                  => array(
				'endpoint' => 'automator_hubspot_get_list_options',
				'event'    => 'on_load',
			),
		);
	}

	/**
	 * Get email text field option config.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       Optional custom label.
	 * @return array
	 */
	public function get_email_option_config( $option_code, $label = null ) {
		return array(
			'option_code' => $option_code,
			'input_type'  => 'text',
			'label'       => $label ?? esc_attr_x( 'Email address', 'HubSpot', 'uncanny-automator' ),
			'description' => '',
			'required'    => true,
			'default'     => '',
		);
	}

	/**
	 * Get update checkbox option config.
	 *
	 * @return array
	 */
	public function get_update_option_config() {
		return array(
			'option_code'   => 'UPDATE',
			'input_type'    => 'checkbox',
			'label'         => esc_html_x( 'If the contact already exists, update their info', 'HubSpot', 'uncanny-automator' ),
			'description'   => '',
			'required'      => false,
			'default_value' => true,
		);
	}
}
