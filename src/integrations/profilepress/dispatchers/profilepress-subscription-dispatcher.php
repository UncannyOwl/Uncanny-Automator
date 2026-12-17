<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use ProfilePress\Core\Membership\Models\Subscription\SubscriptionEntity;

/**
 * Class Profilepress_Subscription_Dispatcher
 *
 * Reads a subscription event while ProfilePress fires it, and hands the triggers what
 * was true at that moment as plain values beside the subscription (R4, R18). The
 * queue runs the triggers later, when the row may have moved on:
 *
 * - activation and trial: the status at that moment. A plan with a set number of
 *   payments is completed in the same call, before the queue runs.
 * - cancellation: the subscription itself and whether a plan change caused it, once
 *   the stored row shows it (ProfilePress fires the hook even when its status write
 *   failed). An admin who deletes a subscription cancels it first and deletes the row
 *   before the queue runs.
 * - expiry: whether a plan change caused it.
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 */
class Profilepress_Subscription_Dispatcher {

	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * @var Profilepress_Helpers|null
	 */
	private static $helpers = null;

	/**
	 * Idempotent: Free and Pro both boot it from load_shared_hooks().
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'ppress_subscription_activated', array( __CLASS__, 'started' ), 10, 1 );
		add_action( 'ppress_subscription_enabled_trial', array( __CLASS__, 'started' ), 10, 1 );
		add_action( 'ppress_subscription_cancelled', array( __CLASS__, 'cancelled' ), 10, 2 );
		add_action( 'ppress_subscription_expired', array( __CLASS__, 'expired' ), 10, 1 );
	}

	/**
	 * Test seam.
	 *
	 * @return void
	 */
	public static function reset_boot() {

		remove_action( 'ppress_subscription_activated', array( __CLASS__, 'started' ), 10 );
		remove_action( 'ppress_subscription_enabled_trial', array( __CLASS__, 'started' ), 10 );
		remove_action( 'ppress_subscription_cancelled', array( __CLASS__, 'cancelled' ), 10 );
		remove_action( 'ppress_subscription_expired', array( __CLASS__, 'expired' ), 10 );

		self::$booted  = false;
		self::$helpers = null;
	}

	/**
	 * @param mixed $subscription
	 *
	 * @return void
	 */
	public static function started( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity ) {
			return;
		}

		do_action( 'automator_profilepress_subscription_started', $subscription, (string) $subscription->get_status() );
	}

	/**
	 * @param mixed $subscription
	 * @param mixed $old_status
	 *
	 * @return void
	 */
	public static function cancelled( $subscription, $old_status = '' ) {

		if ( ! $subscription instanceof SubscriptionEntity ) {
			return;
		}

		// An already-expired subscription keeps `expired` (the trigger ignores it); any other
		// cancellation must read back `cancelled`.
		$saved = self::helpers()->subscription( $subscription->get_id() );

		if ( null === $saved || ! in_array( (string) $saved->get_status(), array( 'cancelled', 'expired' ), true ) ) {
			return;
		}

		do_action(
			'automator_profilepress_subscription_cancelled',
			$subscription,
			is_scalar( $old_status ) ? (string) $old_status : '',
			self::helpers()->is_plan_change_event( $subscription, 'ppress_subscription_cancelled' )
		);
	}

	/**
	 * @param mixed $subscription
	 *
	 * @return void
	 */
	public static function expired( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity ) {
			return;
		}

		do_action(
			'automator_profilepress_subscription_expired',
			$subscription,
			self::helpers()->is_plan_change_event( $subscription, 'ppress_subscription_expired' )
		);
	}

	/**
	 * @return Profilepress_Helpers
	 */
	private static function helpers() {

		if ( null === self::$helpers ) {
			self::$helpers = new Profilepress_Helpers();
		}

		return self::$helpers;
	}
}
