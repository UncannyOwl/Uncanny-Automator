<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact opts out of the account's emails, optionally only one in a chosen
 * list when the platform reads it: `contact.unsubscribed`, found by polling at
 * the license's interval. Constant Contact's opt-out covers the whole account,
 * so the list narrows who fires, not what they left.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Contact_Unsubscribed extends App_Trigger {

	use Constant_Contact_Contact_Change_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CONSTANT_CONTACT_CONTACT_UNSUBSCRIBED', 'CONSTANT_CONTACT' )
			->trigger_meta( 'CONSTANT_CONTACT_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_constant_contact_contact_unsubscribed', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the List field */
				esc_html_x( 'A contact in {{a list:%1$s}} is unsubscribed', 'Constant Contact', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A contact in {{a list}} is unsubscribed', 'Constant Contact', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'contact.unsubscribed';
	}
}
