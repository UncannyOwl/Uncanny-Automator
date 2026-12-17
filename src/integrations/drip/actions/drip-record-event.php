<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Writes;

/**
 * Record a custom event on a Drip subscriber, on `/v3/drip/record-event`.
 * Drip has no points: a site that counted points records an event instead
 * (the lead, 2026-11-25).
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 * @property Drip_Api_Caller $api
 */
class Drip_Record_Event extends \Uncanny_Automator\Recipe\App_Action {

	// A /v3 write the platform takes as a job yields no tokens: its completion only finishes the step.
	use \Uncanny_Automator\Recipe\Background_Job_Without_Tokens;

	use App_V3_Route_Writes;

	/** The most properties Drip takes on one event. */
	const MAX_PROPERTIES = 50;

	/** The highest event value Drip takes, in cents. */
	const MAX_VALUE = 2147483646;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'DRIP' );
		$this->set_action_code( 'DRIP_RECORD_EVENT' );
		$this->set_action_meta( 'DRIP_EVENT_ACTION' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/drip/' ) );
		$this->set_readable_sentence( esc_html_x( 'Record {{an event}} for {{a subscriber}}', 'Drip', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: event name, %2$s: email
				esc_html_x( 'Record {{an event:%1$s}} for {{a subscriber:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_action_meta(),
				'EMAIL:' . $this->get_action_meta()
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
			$this->helpers->get_email_option_config(),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Event name', 'Drip', 'uncanny-automator' ),
				'description'     => esc_html_x( 'For example "Signed up for a webinar". Drip groups events by this name.', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
			),
			array(
				'option_code'       => 'DRIP_EVENT_PROPERTIES',
				'label'             => esc_html_x( 'Properties', 'Drip', 'uncanny-automator' ),
				'description'       => esc_html_x( 'Up to 50. A property named "value" is the event\'s value in cents, a whole number.', 'Drip', 'uncanny-automator' ),
				'input_type'        => 'repeater',
				'relevant_tokens'   => array(),
				'required'          => false,
				'add_row_button'    => esc_html_x( 'Add property', 'Drip', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove property', 'Drip', 'uncanny-automator' ),
				'fields'            => array(
					array(
						'option_code'     => 'PROPERTY_NAME',
						'label'           => esc_html_x( 'Name', 'Drip', 'uncanny-automator' ),
						'input_type'      => 'text',
						'supports_tokens' => true,
						'required'        => true,
					),
					array(
						'option_code'     => 'PROPERTY_VALUE',
						'label'           => esc_html_x( 'Value', 'Drip', 'uncanny-automator' ),
						'input_type'      => 'text',
						'supports_tokens' => true,
						'required'        => false,
					),
				),
			),
			array(
				'option_code'     => 'DRIP_EVENT_OCCURRED_AT',
				'label'           => esc_html_x( 'Date', 'Drip', 'uncanny-automator' ),
				'description'     => esc_html_x( 'When the event happened. Leave empty for now.', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code' => 'DRIP_EVENT_PROSPECT',
				'label'       => esc_html_x( 'Record as a prospect', 'Drip', 'uncanny-automator' ),
				'description' => esc_html_x( 'Drip scores the person as a lead rather than a subscriber.', 'Drip', 'uncanny-automator' ),
				'input_type'  => 'checkbox',
				'is_toggle'   => true,
				'required'    => false,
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
	 * @throws \Exception If the API request fails.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$account = $this->helpers->account_from_parsed( $parsed );
		$email   = $this->helpers->validate_email( $parsed['EMAIL'] ?? '' );
		$name    = $this->helpers->required_from_parsed( $parsed, $this->get_action_meta(), esc_html_x( 'Event name', 'Drip', 'uncanny-automator' ) );

		if ( 255 < mb_strlen( $name ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Event name must be 255 characters or fewer.', 'Drip', 'uncanny-automator' ) );
		}

		$event = array(
			'email'  => $email,
			'action' => $name,
		);

		$properties = $this->properties( $this->helpers->repeater_rows( $action_data, 'DRIP_EVENT_PROPERTIES', $recipe_id, $user_id, $args ) );
		if ( array() !== $properties ) {
			$event['properties'] = $properties;
		}

		$occurred_at = is_scalar( $parsed['DRIP_EVENT_OCCURRED_AT'] ?? null ) ? trim( (string) $parsed['DRIP_EVENT_OCCURRED_AT'] ) : '';
		if ( '' !== $occurred_at ) {
			$event['occurred_at'] = $this->helpers->date_from( $occurred_at, esc_html_x( 'Date', 'Drip', 'uncanny-automator' ) );
		}

		if ( filter_var( $parsed['DRIP_EVENT_PROSPECT'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
			$event['prospect'] = true;
		}

		// A /v3 write the platform takes as a background job is recorded, and the step waits for it.
		$this->deferred( $this->api->record_event( $event, $action_data, $account ) );

		return true;
	}

	/**
	 * The event's properties, by name: text as written, and `value` as the
	 * whole number of cents Drip takes.
	 *
	 * @param array<int, array<string, string>> $rows The repeater's rows.
	 *
	 * @return array<string, string|int>
	 * @throws Action_Error_Exception When a row has no name, there are too many, or the value is no whole number of cents.
	 */
	private function properties( array $rows ) {

		$properties = array();

		foreach ( $rows as $row ) {
			$name = $row['PROPERTY_NAME'] ?? '';
			if ( '' === $name ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'Each property needs a name.', 'Drip', 'uncanny-automator' ) );
			}
			$properties[ $name ] = $row['PROPERTY_VALUE'] ?? '';
		}

		if ( self::MAX_PROPERTIES < count( $properties ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Drip takes up to 50 properties on one event.', 'Drip', 'uncanny-automator' ) );
		}

		if ( array_key_exists( 'value', $properties ) ) {
			$properties['value'] = $this->value_in_cents( $properties['value'] );
		}

		return $properties;
	}

	/**
	 * The event's value: a whole number of cents from 0 to 2,147,483,646.
	 *
	 * @param string $value The property's value.
	 *
	 * @return int
	 * @throws Action_Error_Exception When it isn't one.
	 */
	private function value_in_cents( $value ) {

		if ( 1 !== preg_match( '/\A\d{1,10}\z/', $value ) || self::MAX_VALUE < (int) $value ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s The value. */
					esc_html_x( 'The "value" property must be a whole number of cents from 0 to 2147483646, not "%s".', 'Drip', 'uncanny-automator' ),
					esc_html( $value )
				)
			);
		}

		return (int) $value;
	}
}
