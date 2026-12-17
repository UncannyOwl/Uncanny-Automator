<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact is created in the Constant Contact account, optionally only one in
 * a chosen list when the platform reads it: `contact.created`, found by the
 * platform's polling of the account at the license's interval and delivered to
 * the site. Anyone's contact counts (a sign-up form, an import, Automator's own
 * "Create or update a contact"); a contact added to a list it was not in before
 * does not. An anonymous run: the contact's email never binds a WordPress user
 * (R1); it is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Contact_Created extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CONSTANT_CONTACT_CONTACT_CREATED', 'CONSTANT_CONTACT' )
			->trigger_meta( 'CONSTANT_CONTACT_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_constant_contact_contact_created', 10, 3 );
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
				esc_html_x( 'A contact is created in {{a list:%1$s}}', 'Constant Contact', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A contact is created in {{a list}}', 'Constant Contact', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_list_trigger_config(),
		);
	}

	/**
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( Constant_Contact_Contact_Tokens::define_contact_tokens(), $tokens );
	}

	/**
	 * The event came on the connection in use, is a new contact, and the contact is in the list the recipe names.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'contact.created' === ( $event['event_type'] ?? null )
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args )
			&& $this->helpers->event_in_list( $trigger, $event );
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
			Constant_Contact_Contact_Tokens::hydrate_contact_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['created_at'] ?? '' ) : '' ) )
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
