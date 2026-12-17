<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact's email address is cleaned from a Mailchimp audience (it bounced
 * hard, or was reported as abuse): Mailchimp's `cleaned` event, delivered by
 * the platform.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Mailchimp_App_Helpers $helpers
 */
class Mailchimp_Contact_Cleaned extends App_Trigger {

	use Mailchimp_Platform_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'MAILCHIMP_CONTACT_CLEANED', 'MAILCHIMP' )
			->trigger_meta( 'MAILCHIMP_AUDIENCE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_mailchimp_contact_cleaned', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Audience field */
				esc_html_x( "A contact's email address is cleaned from {{an audience:%1\$s}}", 'Mailchimp', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( "A contact's email address is cleaned from {{an audience}}", 'Mailchimp', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'cleaned';
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function event_tokens() {
		return array(
			'EMAIL'       => array( esc_html_x( 'Email', 'Mailchimp', 'uncanny-automator' ), 'email' ),
			'REASON'      => array( esc_html_x( 'Reason', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'CAMPAIGN_ID' => array( esc_html_x( 'Campaign ID', 'Mailchimp', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param array $data Mailchimp's `data`.
	 *
	 * @return array<string, string>
	 */
	protected function event_token_values( array $data ) {
		return array(
			'EMAIL'       => self::text( $data['email'] ?? '' ),
			'REASON'      => self::text( $data['reason'] ?? '' ),
			'CAMPAIGN_ID' => self::text( $data['campaign_id'] ?? '' ),
		);
	}
}
