<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * The form the trigger names is submitted in the connected HubSpot account:
 * HubSpot's form submissions, found by the platform's timed read (one event a
 * submission, made after the form was watched). An anonymous run: the
 * submission's email never binds a WordPress user; it is a token.
 *
 * Needs HubSpot's `forms` permission, optional on Automator's HubSpot app, so a
 * connection may lack it: the platform then tells the target it is stopped
 * (`hubspot_scope_missing`) until HubSpot is connected again with it
 * (HubSpot_Watch_Status), the form picker shows the platform's refusal, and
 * the field says so. One token for each field of the chosen form, read when
 * the trigger is saved (HubSpot_Form_Fields), beside "All submitted fields".
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Form_Submitted extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_FORM_SUBMITTED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_form_submitted', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		/* translators: %1$s: The HubSpot form. */
		$this->set_sentence( sprintf( esc_html_x( '{{A form:%1$s}} is submitted in HubSpot', 'HubSpot', 'uncanny-automator' ), $this->get_trigger_meta() ) );
		$this->set_readable_sentence( esc_html_x( '{{A form}} is submitted in HubSpot', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * The trigger's field: the form it watches.
	 *
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->watched_form_field( $this->get_trigger_meta() ) );
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$meta   = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$fields = HubSpot_Form_Fields::labelled( self::fields( $trigger ), $this->helpers->form_field_labels( HubSpot_Timed_Watch::form_id( $meta['HUBSPOT_FORM'] ?? null ) ) );

		return array_merge( HubSpot_Form_Tokens::define_tokens( $fields ), $tokens );
	}

	/**
	 * A submission of the form this trigger names, on the connection in use. The platform delivers a submission of
	 * every form one of the site's targets names, so each trigger checks its own.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;
		if ( ! is_array( $event ) || 'form.submitted' !== ( $event['event_type'] ?? null ) || ! is_string( $event['submission_id'] ?? null ) || '' === $event['submission_id'] ) {
			return false;
		}

		$form = HubSpot_Timed_Watch::form_of( $trigger );

		return '' !== $form && HubSpot_Timed_Watch::form_id( $event['form_id'] ?? null ) === $form
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->with_field_tokens( $completed_trigger, HubSpot_Form_Tokens::hydrate_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ), self::fields( $completed_trigger ) ) );
	}

	/**
	 * The chosen form's fields, as the trigger's save read them; none before they are read.
	 *
	 * @param mixed $trigger The trigger, with its saved fields.
	 *
	 * @return array
	 */
	private static function fields( $trigger ) {
		return HubSpot_Form_Fields::stored( is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array() );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
