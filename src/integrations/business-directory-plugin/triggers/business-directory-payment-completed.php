<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Business_Directory_Payment_Completed
 *
 * The `completed` instance of the plugin's `wpbdp_payment_{$status}` hook,
 * which fires only when a payment's status changes to it. Gateway callbacks,
 * free plans, admin-posted listings and CSV imports all complete payments, so
 * the trigger is anonymous. The payment's listing owner is bound as the record
 * owner when bindable_owner_id() allows it; the payer's email is a token, never
 * a binding source.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Payment_Completed extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BUSINESS_DIRECTORY_PAYMENT_COMPLETED', 'BUSINESS_DIRECTORY' )
			->trigger_meta( 'BD_PAYMENT' )
			->trigger_type( 'anonymous' )
			->hook( 'wpbdp_payment_completed', 10, 1 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_pro( false );

		$this->set_sentence( esc_html_x( 'A payment is completed', 'Business Directory Plugin', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'A payment is completed', 'Business Directory Plugin', 'uncanny-automator' ) );
	}

	/**
	 * No options: the hook is status-specific.
	 *
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * Define tokens.
	 *
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {

		return array_merge(
			$tokens,
			$this->item_helpers->payment_token_definitions(),
			$this->item_helpers->listing_token_definitions()
		);
	}

	/**
	 * Validate.
	 *
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$payment = $hook_args[0] ?? null;

		if ( ! is_object( $payment ) || '' === $this->item_helpers->payment_attr( $payment, 'id' ) ) {
			return false;
		}

		$owner_id = $this->item_helpers->bindable_owner_id( $this->item_helpers->payment_listing_id( $payment ) );

		if ( 0 !== $owner_id ) {
			$this->set_user_id( $owner_id );
		}

		return true;
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$payment = $hook_args[0] ?? null;

		return array_merge(
			$this->item_helpers->hydrate_payment_tokens( $payment ),
			$this->item_helpers->hydrate_listing_tokens( $this->item_helpers->payment_listing_id( $payment ) )
		);
	}
}
