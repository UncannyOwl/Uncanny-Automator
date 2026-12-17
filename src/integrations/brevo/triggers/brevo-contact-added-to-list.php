<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact is added to a list in the Brevo account: Brevo's `list_addition`,
 * delivered by the platform. Automator's own "Add a contact to a list" runs it
 * too; the event's `api_key_name` token (empty for an add made in Brevo's own
 * screens, its automations or an import) lets a recipe tell them apart. An
 * anonymous run: the contact's email never binds a WordPress user (R1); it is a
 * token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Brevo_App_Helpers $helpers
 */
class Brevo_Contact_Added_To_List extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BREVO_CONTACT_ADDED_TO_LIST', 'BREVO' )
			->trigger_meta( 'BREVO_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_brevo_list_addition', 10, 3 );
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
				esc_html_x( 'A contact is added to {{a list:%1$s}}', 'Brevo', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A contact is added to {{a list}}', 'Brevo', 'uncanny-automator' ) );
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
		return array_merge( Brevo_Event_Tokens::define_list_tokens(), $tokens );
	}

	/**
	 * The event came on the connection in use, adds a contact to a list, and the list is the one the recipe names.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'list_addition' === ( $event['event_type'] ?? null )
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
			Brevo_Event_Tokens::hydrate_list_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ) )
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
