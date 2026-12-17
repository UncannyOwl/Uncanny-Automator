<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A tag is added to a subscriber in a Drip account: Drip's
 * `subscriber.applied_tag`, delivered by the platform. Automator's own "Add
 * a tag to a subscriber" runs it too: nothing in Drip's event marks it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Tag_Added extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_TAG_ADDED', 'DRIP' )
			->trigger_meta( 'DRIP_TAG' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_applied_tag', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Tag field, %2$s: the Drip account field */
				esc_html_x( '{{A tag:%1$s}} is added to a subscriber in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( '{{A tag}} is added to a subscriber in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_account_trigger_config(),
			$this->helpers->get_tag_trigger_config(),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Drip_Event_Tokens::define_tag_tokens(), $tokens );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->helpers->event_in_account( $trigger, $event ) && $this->helpers->tag_matches( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		$tokens = Drip_Event_Tokens::hydrate_tag_tokens( $event, $this->helpers->date_time_text( $event['occurred_at'] ?? '' ) );

		return Drip_Event_Tokens::field_tokens( $completed_trigger, array_merge( $tokens, array( 'DRIP_TAG' => $tokens['TAG'] ) ) );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
