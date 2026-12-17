<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A tag is removed from a subscriber of a Drip account, by anyone:
 * Automator's own "Remove a tag from a subscriber" runs it too.
 * Drip's `subscriber.removed_tag`, delivered by the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 */
class Drip_Tag_Removed extends App_Trigger {

	use Drip_Event_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'DRIP_TAG_REMOVED', 'DRIP' )
			->trigger_meta( 'DRIP_TAG' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_drip_subscriber_removed_tag', 10, 3 );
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
				esc_html_x( '{{A tag:%1$s}} is removed from a subscriber in {{a Drip account:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_trigger_meta(),
				'DRIP_ACCOUNT:' . $this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( '{{A tag}} is removed from a subscriber in {{a Drip account}}', 'Drip', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'subscriber.removed_tag';
	}

	/**
	 * @return array[]
	 */
	protected function own_options() {
		return array( $this->helpers->get_removed_tag_trigger_config() );
	}

	/**
	 * The tag picked or typed in, ignoring case; "Any tag" matches every tag.
	 *
	 * @param array $trigger The trigger.
	 * @param array $event   The event.
	 *
	 * @return bool
	 */
	protected function own_fields_match( $trigger, array $event ) {
		return $this->helpers->tag_matches( $trigger, $event );
	}

	/**
	 * The tag that was removed.
	 *
	 * @param array<string, string> $tokens The event's tokens.
	 *
	 * @return array<string, string>
	 */
	protected function own_field_tokens( array $tokens ) {
		return array( 'DRIP_TAG' => $tokens['TAG'] );
	}
}
