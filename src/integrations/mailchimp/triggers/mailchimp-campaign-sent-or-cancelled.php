<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A campaign to a Mailchimp audience is sent or cancelled: Mailchimp's
 * `campaign` event, delivered by the platform. Its Status token says which.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Mailchimp_App_Helpers $helpers
 */
class Mailchimp_Campaign_Sent_Or_Cancelled extends App_Trigger {

	use Mailchimp_Platform_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'MAILCHIMP_CAMPAIGN_SENT_OR_CANCELLED', 'MAILCHIMP' )
			->trigger_meta( 'MAILCHIMP_AUDIENCE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_mailchimp_campaign_sent_or_cancelled', 10, 3 );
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
				esc_html_x( 'A campaign to {{an audience:%1$s}} is sent or cancelled', 'Mailchimp', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'A campaign to {{an audience}} is sent or cancelled', 'Mailchimp', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'campaign';
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function event_tokens() {
		return array(
			'CAMPAIGN_ID' => array( esc_html_x( 'Campaign ID', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'SUBJECT'     => array( esc_html_x( 'Subject', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'STATUS'      => array( esc_html_x( 'Status', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'REASON'      => array( esc_html_x( 'Reason', 'Mailchimp', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param array $data Mailchimp's `data`.
	 *
	 * @return array<string, string>
	 */
	protected function event_token_values( array $data ) {
		return array(
			'CAMPAIGN_ID' => self::text( $data['id'] ?? '' ),
			'SUBJECT'     => self::text( $data['subject'] ?? '' ),
			'STATUS'      => self::text( $data['status'] ?? '' ),
			'REASON'      => self::text( $data['reason'] ?? '' ),
		);
	}
}
