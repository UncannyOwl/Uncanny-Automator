<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact is created in the connected HubSpot account: HubSpot's
 * `contact.creation`, delivered by the platform with the contact's properties
 * read back. An anonymous run: the contact's email never binds a WordPress user;
 * it is a token. The account is the connection's own, so there is no account
 * field; a contact an import made fires it only when the trigger says so.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property HubSpot_App_Helpers $helpers
 */
class HubSpot_Contact_Created extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'HUBSPOT_CONTACT_CREATED', 'HUBSPOT' )
			->trigger_meta( 'HUBSPOT_IMPORTED_CONTACTS' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_hubspot_contact_created', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A contact is created in HubSpot', 'HubSpot', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A contact is created in HubSpot', 'HubSpot', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'   => 'HUBSPOT_IMPORTED_CONTACTS',
				'input_type'    => 'checkbox',
				'label'         => esc_html_x( 'Also run for contacts added by an import', 'HubSpot', 'uncanny-automator' ),
				'description'   => esc_html_x( 'Off by default: an import of thousands of contacts would run the recipe once for each.', 'HubSpot', 'uncanny-automator' ),
				'required'      => false,
				'default_value' => false,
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
		return array_merge( HubSpot_Contact_Tokens::define_tokens(), $tokens );
	}

	/**
	 * A contact of the connected account, on the connection in use. A contact an import made (HubSpot's change source
	 * `IMPORT`, the platform's `HubSpotTargetPolicy::IMPORT_SOURCES`) runs only a recipe that lets imports through: the
	 * platform delivers it to the site once any recipe does.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && is_string( $event['contact_id'] ?? null ) && '' !== $event['contact_id']
			&& ( 'IMPORT' !== ( $event['change_source'] ?? '' ) || HubSpot_Trigger_Targets::lets_imports_through( $trigger ) )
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

		return $this->with_field_tokens( $completed_trigger, HubSpot_Contact_Tokens::hydrate_tokens( $event, $this->helpers->date_time_text( is_array( $event ) ? ( $event['occurred_at'] ?? '' ) : '' ) ) );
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
