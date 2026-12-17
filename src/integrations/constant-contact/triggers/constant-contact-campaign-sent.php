<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * An email campaign of the connected Constant Contact account is sent, or sent
 * again: `campaign.sent`, found by the platform's polling of the account at the
 * license's interval. Constant Contact reports only a campaign's last send, so
 * two sends between two reads fire once, for the later. No field: the account
 * is the connection's own. An anonymous run: the event is about no person.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Constant_Contact_App_Helpers $helpers
 */
class Constant_Contact_Campaign_Sent extends App_Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'CONSTANT_CONTACT_CAMPAIGN_SENT', 'CONSTANT_CONTACT' )
			->trigger_meta( 'CONSTANT_CONTACT_CAMPAIGN' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_constant_contact_campaign_sent', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence( esc_html_x( 'An email campaign is sent', 'Constant Contact', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'An email campaign is sent', 'Constant Contact', 'uncanny-automator' ) );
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
			array( 'CAMPAIGN_ID', esc_html_x( 'Campaign ID', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'CAMPAIGN_NAME', esc_html_x( 'Campaign name', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'CAMPAIGN_TYPE', esc_html_x( 'Campaign type', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'CAMPAIGN_ACTIVITY_ID', esc_html_x( 'Campaign activity ID', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'SUBJECT', esc_html_x( 'Subject', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'FROM_NAME', esc_html_x( 'From name', 'Constant Contact', 'uncanny-automator' ), 'text' ),
			array( 'FROM_EMAIL', esc_html_x( 'From email', 'Constant Contact', 'uncanny-automator' ), 'email' ),
			array( 'SENT_AT', esc_html_x( 'Date sent', 'Constant Contact', 'uncanny-automator' ), 'text' ),
		);

		return array_merge(
			array_map(
				static function ( $token ) {
					return array(
						'tokenId'   => $token[0],
						'tokenName' => $token[1],
						'tokenType' => $token[2],
					);
				},
				$defined
			),
			$tokens
		);
	}

	/**
	 * A sent campaign that names its id, delivered on the connection in use.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The event, its id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$event = $hook_args[0] ?? null;

		return is_array( $event ) && 'campaign.sent' === ( $event['event_type'] ?? null )
			&& is_string( $event['campaign_id'] ?? null ) && '' !== $event['campaign_id']
			&& $this->helpers->delivered_on_the_connection_in_use( $hook_args );
	}

	/**
	 * Every token define_tokens() names; '' for what Constant Contact no longer had when the platform read it.
	 *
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
				'CAMPAIGN_ID'          => $text( $event['campaign_id'] ?? null ),
				'CAMPAIGN_NAME'        => $text( $event['name'] ?? null ),
				'CAMPAIGN_TYPE'        => $text( $event['campaign_type'] ?? null ),
				'CAMPAIGN_ACTIVITY_ID' => $text( $event['campaign_activity_id'] ?? null ),
				'SUBJECT'              => $text( $event['subject'] ?? null ),
				'FROM_NAME'            => $text( $event['from_name'] ?? null ),
				'FROM_EMAIL'           => $text( $event['from_email'] ?? null ),
				'SENT_AT'              => $this->helpers->date_time_text( $event['sent_at'] ?? '' ),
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
