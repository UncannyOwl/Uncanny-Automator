<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A marketing campaign email can't be delivered, for good: Brevo's `hard_bounce`,
 * delivered by the platform. Campaign emails only, not transactional ones. An anonymous run: the contact's email never binds a WordPress
 * user (R1); it is a token. No field: the Brevo account is the connection's.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Brevo_App_Helpers $helpers
 */
class Brevo_Campaign_Email_Hard_Bounced extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BREVO_CAMPAIGN_EMAIL_HARD_BOUNCED', 'BREVO' )
			->trigger_meta( 'BREVO_CAMPAIGN_EMAIL' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_brevo_hard_bounce', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A campaign email hard-bounces', 'Brevo', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A campaign email hard-bounces', 'Brevo', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Brevo_Event_Tokens::define_campaign_tokens(), $tokens );
	}

	/**
	 * The event came on the connection in use and is a `hard_bounce`.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'hard_bounce' === ( $event['event_type'] ?? null )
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

		return $this->with_field_tokens(
			$completed_trigger,
			Brevo_Event_Tokens::hydrate_campaign_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ) )
		);
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
