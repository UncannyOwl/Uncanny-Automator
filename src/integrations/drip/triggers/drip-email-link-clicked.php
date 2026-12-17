<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber clicks a link in an email from a Drip account: Drip's
 * `subscriber.clicked_email`, delivered by the platform. A tracking-link
 * click outside an email is another Drip event, not watched.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Email_Link_Clicked extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_EMAIL_LINK_CLICKED', 'DRIP' )
			->trigger_meta( 'DRIP_LINK' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_clicked_email', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Link field, %2$s: the Drip account field */
				esc_html_x( 'A subscriber clicks {{a link:%1$s}} in an email from {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber clicks {{a link}} in an email from {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_account_trigger_config(),
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Link contains', 'Drip', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Leave empty for any link.', 'Drip', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => false,
			),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Drip_Event_Tokens::define_click_tokens(), $tokens );
	}

	/**
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return $this->helpers->event_in_account( $trigger, $event ) && $this->helpers->link_matches( $trigger, $event );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		$tokens = Drip_Event_Tokens::hydrate_click_tokens( $event, $this->helpers->date_time_text( $event['occurred_at'] ?? '' ) );

		return Drip_Event_Tokens::field_tokens( $completed_trigger, array_merge( $tokens, array( 'DRIP_LINK' => $tokens['URL'] ) ) );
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
