<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use ProfilePress\Core\Membership\Models\Order\OrderEntity;
use ProfilePress\Core\Membership\Models\Subscription\SubscriptionEntity;
use WP_User;

/**
 * Class Profilepress_Tokens
 *
 * Define/hydrate pairs for the token groups the ProfilePress triggers share (R23).
 * Every hydrate returns the full keyset, '' or 0 when the record is missing.
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 */
class Profilepress_Tokens {

	/**
	 * @var Profilepress_Helpers
	 */
	private $helpers;

	/**
	 * @param Profilepress_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/* -------------------------------------------------------------------------
	 * Subscriptions.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array[]
	 */
	public function subscription_definitions() {
		return array(
			$this->token( 'SUBSCRIPTION_ID', esc_html_x( 'Subscription ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'PLAN_ID', esc_html_x( 'Plan ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'PLAN_NAME', esc_html_x( 'Plan name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'SUBSCRIPTION_STATUS', esc_html_x( 'Subscription status', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_FREQUENCY', esc_html_x( 'Billing frequency', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'INITIAL_AMOUNT', esc_html_x( 'Initial amount', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'RECURRING_AMOUNT', esc_html_x( 'Recurring amount', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'EXPIRATION_DATE', esc_html_x( 'Expiration date', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'PARENT_ORDER_ID', esc_html_x( 'Parent order ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'GATEWAY_PROFILE_ID', esc_html_x( 'Gateway profile ID', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'CUSTOMER_ID', esc_html_x( 'Customer ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
		);
	}

	/**
	 * @param SubscriptionEntity|null $subscription
	 *
	 * @return array
	 */
	public function subscription_values( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity || ! $subscription->exists() ) {
			return array(
				'SUBSCRIPTION_ID'     => 0,
				'PLAN_ID'             => 0,
				'PLAN_NAME'           => '',
				'SUBSCRIPTION_STATUS' => '',
				'BILLING_FREQUENCY'   => '',
				'INITIAL_AMOUNT'      => 0,
				'RECURRING_AMOUNT'    => 0,
				'EXPIRATION_DATE'     => '',
				'PARENT_ORDER_ID'     => 0,
				'GATEWAY_PROFILE_ID'  => '',
				'CUSTOMER_ID'         => 0,
			);
		}

		return array(
			'SUBSCRIPTION_ID'     => absint( $subscription->get_id() ),
			'PLAN_ID'             => absint( $subscription->get_plan_id() ),
			'PLAN_NAME'           => $this->helpers->plan_name( $subscription->get_plan_id() ),
			'SUBSCRIPTION_STATUS' => (string) $subscription->get_status(),
			'BILLING_FREQUENCY'   => $this->text( $subscription->billing_frequency ),
			'INITIAL_AMOUNT'      => (float) $subscription->get_initial_amount(),
			'RECURRING_AMOUNT'    => (float) $subscription->get_recurring_amount(),
			'EXPIRATION_DATE'     => $this->date( $subscription->expiration_date ),
			'PARENT_ORDER_ID'     => absint( $subscription->get_parent_order_id() ),
			'GATEWAY_PROFILE_ID'  => $this->text( $subscription->get_profile_id() ),
			'CUSTOMER_ID'         => absint( $subscription->get_customer_id() ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Orders.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array[]
	 */
	public function order_definitions() {
		return array(
			$this->token( 'ORDER_ID', esc_html_x( 'Order ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'ORDER_KEY', esc_html_x( 'Order key', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'ORDER_TYPE', esc_html_x( 'Order type', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'PLAN_ID', esc_html_x( 'Plan ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'PLAN_NAME', esc_html_x( 'Plan name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'SUBSCRIPTION_ID', esc_html_x( 'Subscription ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'SUBTOTAL', esc_html_x( 'Subtotal', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'DISCOUNT', esc_html_x( 'Discount', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'TAX', esc_html_x( 'Tax', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'TOTAL', esc_html_x( 'Total', 'ProfilePress', 'uncanny-automator' ), 'float' ),
			$this->token( 'CURRENCY', esc_html_x( 'Currency', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'COUPON_CODE', esc_html_x( 'Coupon code', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'PAYMENT_METHOD', esc_html_x( 'Payment method', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'TRANSACTION_ID', esc_html_x( 'Transaction ID', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'DATE_COMPLETED', esc_html_x( 'Date completed', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_ADDRESS', esc_html_x( 'Billing address', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_CITY', esc_html_x( 'Billing city', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_STATE', esc_html_x( 'Billing state', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_POSTCODE', esc_html_x( 'Billing postcode', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_COUNTRY', esc_html_x( 'Billing country', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'BILLING_PHONE', esc_html_x( 'Billing phone', 'ProfilePress', 'uncanny-automator' ), 'tel' ),
		);
	}

	/**
	 * @param OrderEntity|null $order
	 *
	 * @return array
	 */
	public function order_values( $order ) {

		$keys = array_column( $this->order_definitions(), 'tokenType', 'tokenId' );

		if ( ! $order instanceof OrderEntity || ! $order->exists() ) {
			return array_map(
				function ( $type ) {
					return in_array( $type, array( 'int', 'float' ), true ) ? 0 : '';
				},
				$keys
			);
		}

		return array(
			'ORDER_ID'         => absint( $order->get_id() ),
			'ORDER_KEY'        => $this->text( $order->get_order_key() ),
			'ORDER_TYPE'       => $this->text( $order->order_type ),
			'PLAN_ID'          => absint( $order->get_plan_id() ),
			'PLAN_NAME'        => $this->helpers->plan_name( $order->get_plan_id() ),
			'SUBSCRIPTION_ID'  => absint( $order->get_subscription_id() ),
			'SUBTOTAL'         => (float) $order->get_subtotal(),
			'DISCOUNT'         => (float) $order->get_discount(),
			'TAX'              => (float) $order->get_tax(),
			'TOTAL'            => (float) $order->get_total(),
			'CURRENCY'         => $this->text( $order->currency ),
			'COUPON_CODE'      => $this->text( $order->coupon_code ),
			'PAYMENT_METHOD'   => $this->text( $order->payment_method ),
			'TRANSACTION_ID'   => $this->text( $order->get_transaction_id() ),
			'DATE_COMPLETED'   => $this->date( $order->date_completed ),
			'BILLING_ADDRESS'  => $this->text( $order->billing_address ),
			'BILLING_CITY'     => $this->text( $order->billing_city ),
			'BILLING_STATE'    => $this->text( $order->billing_state ),
			'BILLING_POSTCODE' => $this->text( $order->billing_postcode ),
			'BILLING_COUNTRY'  => $this->text( $order->billing_country ),
			'BILLING_PHONE'    => $this->text( $order->billing_phone ),
		);
	}

	/* -------------------------------------------------------------------------
	 * Registration (trigger 1).
	 * ---------------------------------------------------------------------- */

	/**
	 * The account, the source and one token per ProfilePress custom field.
	 *
	 * @return array[]
	 */
	public function registration_definitions() {

		$tokens = array(
			$this->token( 'USER_ID', esc_html_x( 'User ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'USERNAME', esc_html_x( 'Username', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'USER_EMAIL', esc_html_x( 'User email', 'ProfilePress', 'uncanny-automator' ), 'email' ),
			$this->token( 'FIRST_NAME', esc_html_x( 'First name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'LAST_NAME', esc_html_x( 'Last name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'FORM_ID', esc_html_x( 'Form ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'FORM_NAME', esc_html_x( 'Form name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'REGISTRATION_SOURCE', esc_html_x( 'Registration source', 'ProfilePress', 'uncanny-automator' ) ),
		);

		foreach ( $this->custom_fields() as $token_id => $label ) {
			$tokens[] = $this->token( $token_id, $label );
		}

		return $tokens;
	}

	/**
	 * @param int    $user_id
	 * @param array  $user_data The registration's user data; `user_pass` is never read.
	 * @param int    $form_id
	 * @param string $form_type
	 * @param string $source    `form`, `checkout` or `tab_widget`.
	 *
	 * @return array
	 */
	public function registration_values( $user_id, $user_data, $form_id, $form_type, $source ) {

		$user      = get_userdata( absint( $user_id ) );
		$user_data = is_array( $user_data ) ? $user_data : array();

		$values = array(
			'USER_ID'             => $user instanceof WP_User ? absint( $user->ID ) : 0,
			'USERNAME'            => $user instanceof WP_User ? (string) $user->user_login : '',
			'USER_EMAIL'          => $user instanceof WP_User ? (string) $user->user_email : '',
			'FIRST_NAME'          => $user instanceof WP_User ? (string) $user->first_name : '',
			'LAST_NAME'           => $user instanceof WP_User ? (string) $user->last_name : '',
			'FORM_ID'             => absint( $form_id ),
			'FORM_NAME'           => $this->helpers->form_name( $form_id, $form_type ),
			'REGISTRATION_SOURCE' => (string) $source,
		);

		foreach ( array_keys( $this->custom_fields() ) as $token_id ) {
			$values[ $token_id ] = $this->scalarise( $user_data[ substr( $token_id, strlen( 'CUSTOM_FIELD_' ) ) ] ?? '' );
		}

		return $values;
	}

	/* -------------------------------------------------------------------------
	 * Profile updates (trigger 5).
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array[]
	 */
	public function profile_definitions() {
		return array(
			$this->token( 'USER_ID', esc_html_x( 'User ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'USERNAME', esc_html_x( 'Username', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'USER_EMAIL', esc_html_x( 'User email', 'ProfilePress', 'uncanny-automator' ), 'email' ),
			$this->token( 'FIRST_NAME', esc_html_x( 'First name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'LAST_NAME', esc_html_x( 'Last name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'DISPLAY_NAME', esc_html_x( 'Display name', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'NICKNAME', esc_html_x( 'Nickname', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'WEBSITE', esc_html_x( 'Website', 'ProfilePress', 'uncanny-automator' ), 'url' ),
			$this->token( 'BIO', esc_html_x( 'Biographical info', 'ProfilePress', 'uncanny-automator' ) ),
			$this->token( 'FORM_ID', esc_html_x( 'Form ID', 'ProfilePress', 'uncanny-automator' ), 'int' ),
			$this->token( 'PREVIOUS_EMAIL', esc_html_x( 'Previous email', 'ProfilePress', 'uncanny-automator' ), 'email' ),
			$this->token( 'PREVIOUS_DISPLAY_NAME', esc_html_x( 'Previous display name', 'ProfilePress', 'uncanny-automator' ) ),
		);
	}

	/**
	 * The account as saved, and the core fields read before the update. Custom fields
	 * are written before the hook, so only the core columns have a before value.
	 *
	 * @param int   $user_id
	 * @param int   $form_id
	 * @param mixed $old_user The `WP_User` ProfilePress read before the update.
	 *
	 * @return array
	 */
	public function profile_values( $user_id, $form_id, $old_user ) {

		$user = get_userdata( absint( $user_id ) );

		return array(
			'USER_ID'               => $user instanceof WP_User ? absint( $user->ID ) : 0,
			'USERNAME'              => $user instanceof WP_User ? (string) $user->user_login : '',
			'USER_EMAIL'            => $user instanceof WP_User ? (string) $user->user_email : '',
			'FIRST_NAME'            => $user instanceof WP_User ? (string) $user->first_name : '',
			'LAST_NAME'             => $user instanceof WP_User ? (string) $user->last_name : '',
			'DISPLAY_NAME'          => $user instanceof WP_User ? (string) $user->display_name : '',
			'NICKNAME'              => $user instanceof WP_User ? (string) $user->nickname : '',
			'WEBSITE'               => $user instanceof WP_User ? (string) $user->user_url : '',
			'BIO'                   => $user instanceof WP_User ? (string) $user->description : '',
			'FORM_ID'               => absint( $form_id ),
			'PREVIOUS_EMAIL'        => $old_user instanceof WP_User ? (string) $old_user->user_email : '',
			'PREVIOUS_DISPLAY_NAME' => $old_user instanceof WP_User ? (string) $old_user->display_name : '',
		);
	}

	/* -------------------------------------------------------------------------
	 * Internals.
	 * ---------------------------------------------------------------------- */

	/**
	 * ProfilePress's custom fields, by token ID: the checkout's billing fields, and with
	 * its premium add-on the profile fields and contact infos.
	 *
	 * @return array<string,string>
	 */
	private function custom_fields() {

		if ( ! function_exists( 'ppress_custom_fields_key_value_pair' ) ) {
			return array();
		}

		$fields = array();

		foreach ( (array) ppress_custom_fields_key_value_pair( true ) as $key => $label ) {

			$key = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $key );

			if ( '' === $key || 'user_pass' === $key ) {
				continue;
			}

			$fields[ 'CUSTOM_FIELD_' . $key ] = wp_strip_all_tags( (string) $label );
		}

		return $fields;
	}

	/**
	 * A value as one line of text; lists are comma-separated.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	private function scalarise( $value ) {

		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		if ( ! is_array( $value ) ) {
			return '';
		}

		$flat = array();

		array_walk_recursive(
			$value,
			function ( $item ) use ( &$flat ) {
				if ( is_scalar( $item ) && '' !== (string) $item ) {
					$flat[] = (string) $item;
				}
			}
		);

		return implode( ', ', $flat );
	}

	/**
	 * A stored date; '' for a lifetime subscription, which stores a zero date.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function date( $value ) {

		$value = $this->text( $value );

		return '' === $value || 0 === strpos( $value, '0000-00-00' ) ? '' : $value;
	}

	/**
	 * @param mixed $value
	 *
	 * @return string
	 */
	private function text( $value ) {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array
	 */
	private function token( $id, $name, $type = 'text' ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}
}
