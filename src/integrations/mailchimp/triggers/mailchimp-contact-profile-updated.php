<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * A contact's profile is updated in a Mailchimp audience: Mailchimp's
 * `profile` event, delivered by the platform. Mailchimp also sends it beside
 * an email change, and for a change Automator itself makes.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Mailchimp_App_Helpers $helpers
 */
class Mailchimp_Contact_Profile_Updated extends App_Trigger {

	use Mailchimp_Platform_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'MAILCHIMP_CONTACT_PROFILE_UPDATED', 'MAILCHIMP' )
			->trigger_meta( 'MAILCHIMP_AUDIENCE' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_mailchimp_contact_profile_updated', 10, 3 );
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
				esc_html_x( "A contact's profile is updated in {{an audience:%1\$s}}", 'Mailchimp', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( "A contact's profile is updated in {{an audience}}", 'Mailchimp', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	protected function event_type() {
		return 'profile';
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function event_tokens() {
		return array(
			'EMAIL'      => array( esc_html_x( 'Email', 'Mailchimp', 'uncanny-automator' ), 'email' ),
			'CONTACT_ID' => array( esc_html_x( 'Contact ID', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'WEB_ID'     => array( esc_html_x( 'Contact web ID', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'EMAIL_TYPE' => array( esc_html_x( 'Email format', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'INTERESTS'  => array( esc_html_x( 'Interests', 'Mailchimp', 'uncanny-automator' ), 'text' ),
			'GROUPS'     => array( esc_html_x( 'Groups', 'Mailchimp', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param array $data Mailchimp's `data`.
	 *
	 * @return array<string, string>
	 */
	protected function event_token_values( array $data ) {
		$merges = is_array( $data['merges'] ?? null ) ? $data['merges'] : array();
		$groups = array();
		foreach ( is_array( $merges['GROUPINGS'] ?? null ) ? $merges['GROUPINGS'] : array() as $grouping ) {
			if ( is_array( $grouping ) && '' !== self::text( $grouping['groups'] ?? '' ) ) {
				$groups[] = self::text( $grouping['name'] ?? '' ) . ': ' . self::text( $grouping['groups'] );
			}
		}

		return array(
			'EMAIL'      => self::text( $data['email'] ?? '' ),
			'CONTACT_ID' => self::text( $data['id'] ?? '' ),
			'WEB_ID'     => self::text( $data['web_id'] ?? '' ),
			'EMAIL_TYPE' => self::text( $data['email_type'] ?? '' ),
			'INTERESTS'  => self::text( $merges['INTERESTS'] ?? '' ),
			'GROUPS'     => implode( '; ', $groups ),
		);
	}
}
