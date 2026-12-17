<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Profilepress_User_Subscribes
 *
 * "A user subscribes to {{a plan}}": a subscription becomes active or starts its
 * trial. Both happen without the member's session (Stripe webhooks, the admin,
 * checkout), so the run binds the subscription's customer as the record owner (R1,
 * Q1 a). Profilepress_Subscription_Dispatcher hands over the status at that moment:
 * a plan with a set number of payments is completed before the queue runs. The
 * de-dupe keys on the subscription plus the trigger (R2).
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_User_Subscribes extends Trigger {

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
		return self::new_definition( 'PROFILEPRESS_USER_SUBSCRIBES', 'PROFILEPRESS' )
			->trigger_meta( 'PROFILEPRESS_PLAN' )
			->hook( 'automator_profilepress_subscription_started', 10, 2 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The plan */
				esc_html_x( 'A user subscribes to {{a plan:%1$s}}', 'ProfilePress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user subscribes to {{a plan}}', 'ProfilePress', 'uncanny-automator' ) );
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
					'tokenId'   => 'IS_TRIAL',
					'tokenName' => esc_html_x( 'Is trial', 'ProfilePress', 'uncanny-automator' ),
					'tokenType' => 'text',
				),
			)
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args $subscription, the status when it started.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$subscription = $this->item_helpers->hook_subscription( $hook_args[0] ?? null );

		if ( null === $subscription || ! in_array( $this->started_status( $hook_args ), array( 'active', 'trialling' ), true ) ) {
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

		$subscription = $this->item_helpers->hook_subscription( $hook_args[0] ?? null );
		$is_trial     = null !== $subscription && 'trialling' === $this->started_status( $hook_args );

		$values = $this->item_helpers->tokens()->subscription_values( $subscription );

		// The status that started the run, not the one ProfilePress moved it to since.
		if ( null !== $subscription && '' !== $this->started_status( $hook_args ) ) {
			$values['SUBSCRIPTION_STATUS'] = $this->started_status( $hook_args );
		}

		return array_merge(
			$values,
			array(
				'IS_TRIAL' => $is_trial ? 'yes' : 'no',
			)
		);
	}

	/**
	 * @param array $hook_args
	 *
	 * @return string
	 */
	private function started_status( $hook_args ) {
		return is_scalar( $hook_args[1] ?? null ) ? (string) $hook_args[1] : '';
	}
}
