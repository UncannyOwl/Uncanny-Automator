<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A subscriber visits a page a Drip account has set to trigger a rule.
 * Drip's `subscriber.visited_page`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Page_Visited extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_PAGE_VISITED', 'DRIP' )
			->trigger_meta( 'DRIP_PAGE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_visited_page', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Page field, %2$s: the Drip account field */
				esc_html_x( 'A subscriber visits {{a page:%1$s}} tracked in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A subscriber visits {{a page}} tracked in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.visited_page';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array(
			$this->helpers->get_text_trigger_config(
				'DRIP_PAGE',
				esc_html_x( 'Page URL contains', 'Drip', 'uncanny-automator' ),
				esc_html_x( 'Leave empty for any page.', 'Drip', 'uncanny-automator' )
			),
		);
	}

	/**
	 * A page URL that contains the text, ignoring case; empty matches every page.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return Drip_Event_Filters::contains( $trigger, 'DRIP_PAGE', $event['url'] ?? null );
	}

	/**
	 * The page that was visited.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_PAGE' => $tokens['URL'] );
	}
}
