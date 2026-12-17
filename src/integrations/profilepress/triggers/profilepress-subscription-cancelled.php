<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Profilepress_Subscription_Cancelled
 *
 * "A user's subscription to {{a plan}} is cancelled". Runs as the subscription's
 * customer (R1, Q1 a). Skips the cancellations that change no access (Q3 a, CR3 b):
 * a plan change's old subscription or conflicting duplicate, a subscription that had
 * already expired, and a pending one that checkout cleans up. The previous status is
 * a token. Access continues until the expiration date for recurring plans.
 * Profilepress_Subscription_Dispatcher hands over the event as ProfilePress fired it,
 * so a subscription an admin deletes (cancelled first, then deleted) still runs it.
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_Subscription_Cancelled extends Trigger {

	/**
	 * Request-scoped de-dupe, keyed "{subscription_id}:{trigger ID}".
	 *
	 * @var array<string,bool>
	 */
	private static $fired = array();

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'PROFILEPRESS_SUBSCRIPTION_CANCELLED', 'PROFILEPRESS' )
			->trigger_meta( 'PROFILEPRESS_PLAN' )
			->hook( 'automator_profilepress_subscription_cancelled', 10, 3 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The plan */
				esc_html_x( "A user's subscription to {{a plan:%1\$s}} is cancelled", 'ProfilePress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( "A user's subscription to {{a plan}} is cancelled", 'ProfilePress', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Plan', 'ProfilePress', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'plans' ),
			),
		);
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge(
			$tokens,
			$this->item_helpers->tokens()->subscription_definitions(),
			array(
				array(
					'tokenId'   => 'PREVIOUS_STATUS',
					'tokenName' => esc_html_x( 'Previous status', 'ProfilePress', 'uncanny-automator' ),
					'tokenType' => 'text',
				),
			)
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args $subscription, $old_status, whether a plan change caused it.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$subscription = $this->item_helpers->event_subscription( $hook_args[0] ?? null );
		$old_status   = is_scalar( $hook_args[1] ?? null ) ? (string) $hook_args[1] : '';

		if ( null === $subscription || in_array( $old_status, array( 'cancelled', 'expired', 'pending' ), true ) ) {
			return false;
		}

		// Part of a plan change, read when ProfilePress fired the hook (Q3 a, CR3 b).
		if ( ! empty( $hook_args[2] ) ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_plan( $this->item_helpers->selected_value( $trigger, $this->get_trigger_meta() ), $subscription->get_plan_id() ) ) {
			return false;
		}

		// Record owner (R1, Q1 a): the customer's own account, never another administrator.
		$user = $this->item_helpers->record_owner( $subscription );

		if ( null === $user || ! automator_can_bind_user( $user ) ) {
			return false;
		}

		$key = absint( $subscription->get_id() ) . ':' . absint( $trigger['ID'] ?? 0 );

		if ( isset( self::$fired[ $key ] ) ) {
			return false;
		}

		self::$fired[ $key ] = true;

		$this->set_user_id( $user->ID );

		return true;
	}

	/**
	 * Test seam for the de-dupe state.
	 *
	 * @return void
	 */
	public static function reset_fired() {
		self::$fired = array();
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		$subscription = $this->item_helpers->event_subscription( $hook_args[0] ?? null );

		return array_merge(
			$this->item_helpers->tokens()->subscription_values( $subscription ),
			array(
				'PREVIOUS_STATUS' => null !== $subscription && is_scalar( $hook_args[1] ?? null ) ? (string) $hook_args[1] : '',
			)
		);
	}
}
