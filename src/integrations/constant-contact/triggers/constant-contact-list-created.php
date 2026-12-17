<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact list is created in the connected Constant Contact account:
 * `list.created`, found by the platform's polling of the account at the
 * license's interval. No field: the account is the connection's own. An
 * anonymous run: the event is about no person.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_List_Created extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CONSTANT_CONTACT_LIST_CREATED', 'CONSTANT_CONTACT' )
			->trigger_meta( 'CONSTANT_CONTACT_NEW_LIST' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_constant_contact_list_created', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'A list is created', 'Constant Contact', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A list is created', 'Constant Contact', 'uncanny-automator' ) );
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
		$defined = array(
			array( 'LIST_ID', esc_html_x( 'List ID', 'Constant Contact', 'uncanny-automator' ) ),
			array( 'LIST_NAME', esc_html_x( 'List name', 'Constant Contact', 'uncanny-automator' ) ),
			array( 'LIST_DESCRIPTION', esc_html_x( 'List description', 'Constant Contact', 'uncanny-automator' ) ),
			array( 'LIST_FAVORITE', esc_html_x( 'Favourite list', 'Constant Contact', 'uncanny-automator' ) ),
			array( 'CREATED_AT', esc_html_x( 'Date created', 'Constant Contact', 'uncanny-automator' ) ),
		);

		return array_merge(
			array_map(
				static function ( $token ) {
					return array(
						'tokenId'   => $token[0],
						'tokenName' => $token[1],
						'tokenType' => 'text',
					);
				},
				$defined
			),
			$tokens
		);
	}

	/**
	 * A new list that names its id, delivered on the connection in use.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'list.created' === ( $event['event_type'] ?? null )
			&& is_string( $event['list_id'] ?? null ) && '' !== $event['list_id']
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args );
	}

	/**
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         The event, its id and the connection.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$event = is_array( $hook_args[0] ?? null ) ? $hook_args[0] : array();
		$text  = static function ( $value ) {
			return is_string( $value ) ? $value : '';
		};

		return $this->with_field_tokens(
			$completed_trigger,
			array(
				'LIST_ID'          => $text( $event['list_id'] ?? null ),
				'LIST_NAME'        => $text( $event['name'] ?? null ),
				'LIST_DESCRIPTION' => $text( $event['description'] ?? null ),
				'LIST_FAVORITE'    => true === ( $event['favorite'] ?? null ) ? esc_html_x( 'Yes', 'Constant Contact', 'uncanny-automator' ) : esc_html_x( 'No', 'Constant Contact', 'uncanny-automator' ),
				'CREATED_AT'       => $this->helpers->date_time_text( $event['created_at'] ?? '' ),
			)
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
