<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Find a subscriber in a Drip account, by email or Drip subscriber ID, on `/v3/drip/find-subscriber`: one read of
 * Drip's `GET /v2/{account_id}/subscribers/{id_or_email}`, 0 credits.
 *
 * Not found is no failure: the answer is a success whose `found` is false and whose subscriber members are null, so
 * the action completes, Found reads `false` and the subscriber tokens are empty. Found holds `true` or `false`, as a
 * declared app's Found token does, so a filter compares it the same way ("A token meets a condition": Found is
 * true). Every refusal, an account the connection doesn't reach included, is the shared caller's.
 *
 * It runs in the foreground: a filter after it in the same run reads its Found token, which a background run
 * would hydrate only after the filter had read it empty. It is a read, so it carries no Idempotency-Key and
 * never goes to the background on the platform either.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 * @property Drip_Api_Caller $api
 */
class Drip_Find_Subscriber extends \Uncanny_Automator\Recipe\App_Action {

	/** The Found token's value when the subscriber is found, as a declared app's Found token holds it. */
	const FOUND = 'true';

	/** The Found token's value when the account has no such subscriber. */
	const NOT_FOUND = 'false';

	/** A Drip subscriber ID, as the route takes it. */
	const SUBSCRIBER_ID_PATTERN = '/\A[A-Za-z0-9_-]{1,64}\z/';

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'DRIP' );
		$this->set_action_code( 'DRIP_FIND_SUBSCRIBER' );
		$this->set_action_meta( 'EMAIL' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );
		// A filter after this action in the same run reads its tokens: they must exist before the next step runs.
		$this->set_background_processing( false );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/drip/' ) );
		$this->set_readable_sentence( esc_html_x( 'Find {{a subscriber}} in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				/* translators: 1: Email 2: Drip account */
				esc_html_x( 'Find {{a subscriber:%1$s}} in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_action_meta(),
				'DRIP_ACCOUNT:' . $this->get_action_meta()
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_account_option_config(),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Email', 'Drip', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Required unless Subscriber ID is filled.', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'email',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'DRIP_SUBSCRIBER_ID',
				'label'           => esc_html_x( 'Subscriber ID', 'Drip', 'uncanny-automator' ),
				'description'     => esc_html_x( "Drip's subscriber ID. When both are filled, the ID is used and the email is not looked up.", 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
		);
	}

	/**
	 * Define the action's tokens: Found, then the subscriber's fields, empty when not found.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'FOUND'          => array(
				'name' => esc_html_x( 'Subscriber found (true or false)', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'SUBSCRIBER_ID'  => array(
				'name' => esc_html_x( 'Subscriber ID', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'EMAIL'          => array(
				'name' => esc_html_x( 'Email', 'Drip', 'uncanny-automator' ),
				'type' => 'email',
			),
			'STATUS'         => array(
				'name' => esc_html_x( 'Status', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FIRST_NAME'     => array(
				'name' => esc_html_x( 'First name', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'LAST_NAME'      => array(
				'name' => esc_html_x( 'Last name', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'TAGS'           => array(
				'name' => esc_html_x( 'Tags', 'Drip', 'uncanny-automator' ),
				'type' => 'text',
			),
			'LEAD_SCORE'     => array(
				'name' => esc_html_x( 'Lead score', 'Drip', 'uncanny-automator' ),
				'type' => 'int',
			),
			'LIFETIME_VALUE' => array(
				'name' => esc_html_x( 'Lifetime value', 'Drip', 'uncanny-automator' ),
				'type' => 'float',
			),
			'CREATED_AT'     => array(
				'name' => esc_html_x( 'Created at', 'Drip', 'uncanny-automator' ),
				'type' => 'date',
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws \Exception When an input is refused, the platform refuses the call, or its answer says nothing of found.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$account  = $this->helpers->account_from_parsed( $parsed );
		$response = $this->api->find_subscriber( $this->lookup( $parsed ), $account );

		$this->hydrate_tokens( self::token_values( is_array( $response['data'] ?? null ) ? $response['data'] : array() ) );

		return true;
	}

	/**
	 * Who to look up: the subscriber ID when it is filled (it wins, and the email is not sent), else the email.
	 * Checked here only as far as a wasted call is avoided; the platform checks the rest.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array<string, string> `subscriber_id`, or `email`.
	 * @throws Action_Error_Exception When neither is filled, or the one sent can't be one.
	 */
	private function lookup( array $parsed ) {

		$id = is_scalar( $parsed['DRIP_SUBSCRIBER_ID'] ?? null ) ? trim( (string) $parsed['DRIP_SUBSCRIBER_ID'] ) : '';

		if ( '' !== $id ) {
			if ( 1 !== preg_match( self::SUBSCRIBER_ID_PATTERN, $id ) ) {
				throw Action_Error_Exception::validation_failed(
					sprintf(
						/* translators: %s The Subscriber ID field's value. */
						esc_html_x( '"%s" is not a Drip subscriber ID: up to 64 letters, digits, dashes or underscores.', 'Drip', 'uncanny-automator' ),
						esc_html( $id )
					)
				);
			}

			return array( 'subscriber_id' => $id );
		}

		$email = is_scalar( $parsed[ $this->get_action_meta() ] ?? null ) ? trim( (string) $parsed[ $this->get_action_meta() ] ) : '';

		if ( '' === $email ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Fill in Email or Subscriber ID.', 'Drip', 'uncanny-automator' ) );
		}

		return array( 'email' => $this->helpers->validate_email( $email ) );
	}

	/**
	 * The tokens of a success answer: Found, and each subscriber field when found, '' when not.
	 *
	 * @param array $data The answer's `data`.
	 *
	 * @return array<string, string>
	 * @throws Action_Error_Exception When the answer doesn't say whether the subscriber was found.
	 */
	private static function token_values( array $data ) {

		$found = $data['found'] ?? null;

		if ( ! is_bool( $found ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( "Drip's answer doesn't say whether the subscriber was found.", 'Drip', 'uncanny-automator' ) );
		}

		$values = array( 'FOUND' => $found ? self::FOUND : self::NOT_FOUND );

		foreach ( self::answer_members() as $token => $member ) {
			$values[ $token ] = $found ? self::text( $data[ $member ] ?? null ) : '';
		}

		return $values;
	}

	/**
	 * Each subscriber token and the member of the found answer it reads, Drip's own name.
	 *
	 * @return array<string, string>
	 */
	private static function answer_members() {
		return array(
			'SUBSCRIBER_ID'  => 'id',
			'EMAIL'          => 'email',
			'STATUS'         => 'status',
			'FIRST_NAME'     => 'first_name',
			'LAST_NAME'      => 'last_name',
			'TAGS'           => 'tags',
			'LEAD_SCORE'     => 'lead_score',
			'LIFETIME_VALUE' => 'lifetime_value',
			'CREATED_AT'     => 'created_at',
		);
	}

	/**
	 * A member's value as a token holds it: a list on one line joined with ", ", null (Drip left it out) as ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text( $value ) {

		if ( is_array( $value ) ) {
			return implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
		}

		return is_scalar( $value ) && ! is_bool( $value ) ? (string) $value : '';
	}
}
