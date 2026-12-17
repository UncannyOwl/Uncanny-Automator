<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Profilepress_Add_User_To_Plan
 *
 * "Add the user to {{a plan}}" through ProfilePress's own API, as its Add Order and
 * Add Customer screens do: the user becomes a customer, then gets a completed order
 * and an active subscription to the plan (Q5 a), and ProfilePress completes the order,
 * so "A user completes an order" and its order emails follow (CR5 a). An empty amount
 * is the plan's price; a typed amount, 0 included, is used as typed (Q6 a).
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_Add_User_To_Plan extends Action {

	/**
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'PROFILEPRESS' );
		$this->set_action_code( 'PROFILEPRESS_ADD_USER_TO_PLAN' );
		$this->set_action_meta( 'PROFILEPRESS_PLAN' );
		$this->set_is_pro( false );
		$this->set_requires_user( true );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The plan */
				esc_html_x( 'Add the user to {{a plan:%1$s}}', 'ProfilePress', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add the user to {{a plan}}', 'ProfilePress', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'Plan', 'ProfilePress', 'uncanny-automator' ),
				'input_type'  => 'select',
				'required'    => true,
				'options'     => array(),
				'remote_data' => $this->item_helpers->remote_data_load_config( 'plans_strict' ),
			),
			array(
				'option_code' => 'PROFILEPRESS_AMOUNT',
				'label'       => esc_html_x( 'Amount', 'ProfilePress', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => false,
				'description' => esc_html_x( "The order's amount. Leave empty to use the plan's price.", 'ProfilePress', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'ORDER_ID'            => array(
				'name' => esc_html_x( 'Order ID', 'ProfilePress', 'uncanny-automator' ),
				'type' => 'int',
			),
			'SUBSCRIPTION_ID'     => array(
				'name' => esc_html_x( 'Subscription ID', 'ProfilePress', 'uncanny-automator' ),
				'type' => 'int',
			),
			'SUBSCRIPTION_STATUS' => array(
				'name' => esc_html_x( 'Subscription status', 'ProfilePress', 'uncanny-automator' ),
				'type' => 'text',
			),
			'EXPIRATION_DATE'     => array(
				'name' => esc_html_x( 'Expiration date', 'ProfilePress', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws Action_Error_Exception When an input is invalid, the plan is missing, or ProfilePress does not subscribe the user.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! $this->item_helpers->plugin_ready() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'ProfilePress is not active.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$user_id = absint( $user_id );

		if ( 0 === $user_id || false === get_userdata( $user_id ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The action needs a user.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$plan_id = $this->item_helpers->positive_int( $parsed[ $this->get_action_meta() ] ?? '' );

		if ( 0 === $plan_id ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A plan is required.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$plan = ppress_get_plan( $plan_id );

		if ( ! $plan->exists() ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: The plan ID */
					esc_html_x( 'Plan %d was not found.', 'ProfilePress', 'uncanny-automator' ),
					absint( $plan_id )
				)
			);
		}

		$amount = trim( (string) ( $parsed['PROFILEPRESS_AMOUNT'] ?? '' ) );

		if ( '' === $amount ) {
			$amount = (string) $plan->get_price();
		} elseif ( 1 !== preg_match( '/^\d+(\.\d+)?$/', $amount ) ) {
			// ProfilePress strips anything but digits and dots from an amount, so "1e2" would be saved as 12.
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The amount must be a plain number of 0 or more, such as 25 or 25.50.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$customer_id = ppress_create_customer( $user_id );

		if ( is_wp_error( $customer_id ) || 0 === absint( $customer_id ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'ProfilePress could not make the user a customer.', 'ProfilePress', 'uncanny-automator' ) );
		}

		// ProfilePress keeps the user's pre-customer lookup for the rest of the request, so a
		// later step of this run would read the user as no customer (R12).
		if ( function_exists( 'ppress_cache_transform_flush' ) ) {
			ppress_cache_transform_flush( 'customer_factory_from_user_id_' . $user_id );
		}

		// ProfilePress's own duplicate check reads the customer's subscriptions through a
		// 60-second cache, which an earlier step of this run can leave stale (R12).
		$this->item_helpers->flush_customer_subscriptions( $customer_id );

		$result = ppress_subscribe_user_to_plan(
			$plan_id,
			absint( $customer_id ),
			array(
				'amount'       => $amount,
				'order_status' => 'completed',
			)
		);

		if ( is_wp_error( $result ) ) {
			throw Action_Error_Exception::execution_failed(
				sprintf(
					/* translators: %s: ProfilePress's reason */
					esc_html_x( 'ProfilePress did not add the user to the plan: %s', 'ProfilePress', 'uncanny-automator' ),
					esc_html( $result->get_error_message() )
				)
			);
		}

		$this->item_helpers->flush_customer_subscriptions( $customer_id );

		// The end state, read from the rows (R12).
		$subscription = $this->item_helpers->subscription( $result['subscription_id'] ?? 0 );

		if ( null === $subscription || ! in_array( (string) $subscription->get_status(), array( 'active', 'trialling' ), true ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'ProfilePress did not activate the subscription.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$order = $this->item_helpers->order( $result['order_id'] ?? 0 );

		if ( null === $order || ! $order->is_completed() || absint( $order->get_subscription_id() ) !== absint( $subscription->get_id() ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'ProfilePress did not complete the order for the subscription.', 'ProfilePress', 'uncanny-automator' ) );
		}

		$this->hydrate_tokens(
			array(
				'ORDER_ID'            => absint( $order->get_id() ),
				'SUBSCRIPTION_ID'     => absint( $subscription->get_id() ),
				'SUBSCRIPTION_STATUS' => (string) $subscription->get_status(),
				'EXPIRATION_DATE'     => $this->item_helpers->tokens()->date( $subscription->expiration_date ),
			)
		);

		return true;
	}
}
