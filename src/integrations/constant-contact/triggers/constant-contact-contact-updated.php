<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact that existed at the platform's previous read of the account is
 * changed, optionally only one in a chosen list when the platform reads it:
 * `contact.updated`, found by polling at the license's interval. A contact
 * created since the previous read fires "A contact is created" instead, and
 * several changes between two reads fire once, at the last.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Contact_Updated extends App_Trigger {

	use Constant_Contact_Contact_Change_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CONSTANT_CONTACT_CONTACT_UPDATED', 'CONSTANT_CONTACT' )
			->trigger_meta( 'CONSTANT_CONTACT_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_constant_contact_contact_updated', 10, 3 );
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
				esc_html_x( 'A contact is updated in {{a list:%1$s}}', 'Constant Contact', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A contact is updated in {{a list}}', 'Constant Contact', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'contact.updated';
	}
}
