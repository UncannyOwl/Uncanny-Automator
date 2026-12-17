<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName
namespace Uncanny_Automator\Integrations\Mailchimp;

/**
 * Class ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED
 *
 * @package Uncanny_Automator
 * @property Mailchimp_App_Helpers $helpers
 * @property Mailchimp_Api_Caller $api
 * @property Mailchimp_Webhooks $webhooks
 */
class ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED extends \Uncanny_Automator\Recipe\App_Trigger {

	/**
	 * The trigger's code, field, type and hook. The hand-pasted webhook fires the hook with Mailchimp's body; the
	 * platform's delivery fires it with the same body, its event id and its connection ({@see Mailchimp_Event_Fanout}).
	 *
	 * @since 8.3.0
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED', 'MAILCHIMP' )
			->trigger_meta( 'ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED_META' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_mailchimp_webhook_received_upemail', 10, 3 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_is_login_required( false );
		$this->set_is_pro( false );
		$this->set_uses_api( true );
		$this->require_triggers_enabled();
		$this->set_readable_sentence( esc_html_x( 'A contact email is changed', 'Mailchimp', 'uncanny-automator' ) );
		$this->set_sentence( esc_html_x( 'A contact email is changed', 'Mailchimp', 'uncanny-automator' ) );
	}

	/**
	 * Every change the hand-pasted webhook sends, as released; from the platform, a change on an audience "Any
	 * audience" covers ({@see Mailchimp_Audiences::covers_any()}), since this trigger picks no audience.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args Mailchimp's body, and from the platform its event id and connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$connection_id = $hook_args[2] ?? null;
		if ( ! is_string( $connection_id ) || '' === $connection_id ) {
			return true;
		}

		$list_id = $hook_args[0]['data']['list_id'] ?? null;

		return is_string( $list_id ) && Mailchimp_Audiences::covers_any( $connection_id, $list_id );
	}

	/**
	 * A platform delivery's event id, this recipe and this trigger: a redelivered event is charged once. The
	 * hand-pasted webhook passes no id, so its run is charged as before.
	 *
	 * @since 8.3.0
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args Mailchimp's body, and from the platform its event id and connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}
}
