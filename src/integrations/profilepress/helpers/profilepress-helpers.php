<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use ProfilePress\Core\Classes\FormRepository;
use ProfilePress\Core\Membership\Emails\SubscriptionCancelledNotification;
use ProfilePress\Core\Membership\Emails\SubscriptionExpiredNotification;
use ProfilePress\Core\Membership\Models\Customer\CustomerEntity;
use ProfilePress\Core\Membership\Models\Order\OrderEntity;
use ProfilePress\Core\Membership\Models\Order\OrderFactory;
use ProfilePress\Core\Membership\Models\Subscription\SubscriptionEntity;
use ProfilePress\Core\Membership\Models\Subscription\SubscriptionFactory;
use ProfilePress\Core\Membership\Repositories\PlanRepository;
use ProfilePress\Core\Membership\Repositories\SubscriptionRepository;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_User;

/**
 * Class Profilepress_Helpers
 *
 * Pickers, record reads and the record-owner binding the ProfilePress parts share.
 * Records are read through ProfilePress's own factories and repositories (R13).
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 */
class Profilepress_Helpers extends Abstract_Helpers {

	/**
	 * Registers the loopback adapters (R18). Static callback: every helper instance,
	 * Pro's included, shares one registration.
	 */
	public function __construct() {
		add_filter( 'automator_trigger_object_codec_adapters', array( self::class, 'register_codec_adapters' ) );
	}

	/**
	 * A Stripe webhook fires ProfilePress's subscription and order hooks on `init`
	 * priority 9 and then exits, so the queued run reaches the trigger in a loopback.
	 * The entities travel by ID and are reloaded through ProfilePress's factories.
	 *
	 * @param array $adapters Adapters keyed by class name.
	 *
	 * @return array
	 */
	public static function register_codec_adapters( $adapters ) {

		$adapters[ SubscriptionEntity::class ] = array(
			'encode' => function ( $subscription ) {
				return (int) $subscription->get_id();
			},
			'decode' => function ( $id ) {
				return SubscriptionFactory::fromId( $id );
			},
		);

		$adapters[ OrderEntity::class ] = array(
			'encode' => function ( $order ) {
				return (int) $order->get_id();
			},
			'decode' => function ( $id ) {
				return OrderFactory::fromId( $id );
			},
		);

		return $adapters;
	}

	/**
	 * Are ProfilePress's membership classes loaded?
	 *
	 * @return bool
	 */
	public function plugin_ready() {
		return defined( 'PPRESS_VERSION_NUMBER' ) && class_exists( SubscriptionFactory::class ) && function_exists( 'ppress_get_plan' );
	}

	/* -------------------------------------------------------------------------
	 * Pickers (R14).
	 * ---------------------------------------------------------------------- */

	/**
	 * Plans, "Any plan" first, for triggers.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_plans( $request ): array {
		return $this->remote_data_success( $this->get_plan_options( true ) );
	}

	/**
	 * Plans without "Any", for actions, conditions and the loop filter.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_plans_strict( $request ): array {
		return $this->remote_data_success( $this->get_plan_options( false ) );
	}

	/**
	 * Registration sources, "Any form" first, for trigger 1.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_registration_forms( $request ): array {
		return $this->remote_data_success( $this->get_registration_form_options() );
	}

	/**
	 * Every plan, active and inactive, newest first, as ProfilePress lists them.
	 *
	 * @param bool $include_any Prepend "Any plan".
	 *
	 * @return array[]
	 */
	public function get_plan_options( $include_any ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any plan', 'ProfilePress', 'uncanny-automator' ),
				'value' => '-1',
			);
		}

		if ( ! $this->plugin_ready() ) {
			return $options;
		}

		foreach ( (array) PlanRepository::init()->retrieveAll() as $plan ) {
			$options[] = array(
				'text'  => (string) $plan->get_name(),
				'value' => (string) $plan->get_id(),
			);
		}

		return $options;
	}

	/**
	 * "Any form", every registration and melange form, the membership checkout and the
	 * login/registration widget. Form IDs repeat across form types, so each value is
	 * `{type}:{form_id}`.
	 *
	 * @return array[]
	 */
	public function get_registration_form_options() {

		$options = array(
			array(
				'text'  => esc_html_x( 'Any form', 'ProfilePress', 'uncanny-automator' ),
				'value' => '-1',
			),
		);

		if ( $this->plugin_ready() && class_exists( FormRepository::class ) ) {

			foreach ( array( FormRepository::REGISTRATION_TYPE, FormRepository::MELANGE_TYPE ) as $type ) {

				foreach ( (array) FormRepository::get_forms( $type ) as $form ) {
					$options[] = array(
						'text'  => (string) ( $form['name'] ?? '' ),
						'value' => $type . ':' . absint( $form['form_id'] ?? 0 ),
					);
				}
			}
		}

		$options[] = array(
			'text'  => esc_html_x( 'Membership checkout', 'ProfilePress', 'uncanny-automator' ),
			'value' => 'checkout:0',
		);

		$options[] = array(
			'text'  => esc_html_x( 'Login/registration widget', 'ProfilePress', 'uncanny-automator' ),
			'value' => 'tab_widget:0',
		);

		return $options;
	}

	/* -------------------------------------------------------------------------
	 * Selections.
	 * ---------------------------------------------------------------------- */

	/**
	 * A saved selection as a trimmed string, '' when missing or not scalar.
	 *
	 * @param array  $trigger
	 * @param string $option_code
	 *
	 * @return string
	 */
	public function selected_value( $trigger, $option_code ) {

		$value = $trigger['meta'][ $option_code ] ?? '';

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Does a plan selection match the record's plan? "Any plan" is the string '-1',
	 * compared before any cast (R15); an empty or invalid selection matches nothing.
	 *
	 * @param string $selected
	 * @param int    $plan_id
	 *
	 * @return bool
	 */
	public function matches_plan( $selected, $plan_id ) {

		if ( '-1' === $selected ) {
			return true;
		}

		$selected_id = $this->positive_int( $selected );

		return 0 < $selected_id && absint( $plan_id ) === $selected_id;
	}

	/**
	 * An int, or a string of digits, above 0; anything else is 0.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function positive_int( $value ) {

		if ( is_string( $value ) ) {
			$value = trim( $value );
			$value = '' !== $value && ctype_digit( $value ) ? (int) $value : 0;
		}

		return is_int( $value ) && 0 < $value ? $value : 0;
	}

	/* -------------------------------------------------------------------------
	 * Records.
	 * ---------------------------------------------------------------------- */

	/**
	 * A saved subscription, read from its row, or null.
	 *
	 * @param mixed $subscription_id
	 *
	 * @return SubscriptionEntity|null
	 */
	public function subscription( $subscription_id ) {

		$subscription_id = $this->positive_int( $subscription_id );

		if ( 0 === $subscription_id || ! $this->plugin_ready() ) {
			return null;
		}

		$subscription = SubscriptionFactory::fromId( $subscription_id );

		return $subscription->exists() ? $subscription : null;
	}

	/**
	 * The subscription a hook passed, re-read from its row, or null when the hook passed
	 * no saved subscription (a failed write leaves the ID false).
	 *
	 * @param mixed $subscription
	 *
	 * @return SubscriptionEntity|null
	 */
	public function hook_subscription( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity || ! $subscription->exists() ) {
			return null;
		}

		return $this->subscription( $subscription->get_id() );
	}

	/**
	 * A saved order, read from its row, or null.
	 *
	 * @param mixed $order_id
	 *
	 * @return OrderEntity|null
	 */
	public function order( $order_id ) {

		$order_id = $this->positive_int( $order_id );

		if ( 0 === $order_id || ! $this->plugin_ready() ) {
			return null;
		}

		$order = OrderFactory::fromId( $order_id );

		return $order->exists() ? $order : null;
	}

	/**
	 * The order a hook passed, re-read from its row, or null.
	 *
	 * @param mixed $order
	 *
	 * @return OrderEntity|null
	 */
	public function hook_order( $order ) {

		if ( ! $order instanceof OrderEntity || ! $order->exists() ) {
			return null;
		}

		return $this->order( $order->get_id() );
	}

	/**
	 * A plan's name, '' when the plan is gone.
	 *
	 * @param mixed $plan_id
	 *
	 * @return string
	 */
	public function plan_name( $plan_id ) {

		$plan_id = $this->positive_int( $plan_id );

		if ( 0 === $plan_id || ! $this->plugin_ready() ) {
			return '';
		}

		$plan = ppress_get_plan( $plan_id );

		return $plan->exists() ? (string) $plan->get_name() : '';
	}

	/**
	 * Does the plan still exist? A recipe keeps a plan's ID after the plan is deleted.
	 *
	 * @param mixed $plan_id
	 *
	 * @return bool
	 */
	public function plan_exists( $plan_id ) {

		$plan_id = $this->positive_int( $plan_id );

		return 0 !== $plan_id && $this->plugin_ready() && ppress_get_plan( $plan_id )->exists();
	}

	/**
	 * A registration form's name, '' for the checkout, the widget or a missing form.
	 *
	 * @param int    $form_id
	 * @param string $type
	 *
	 * @return string
	 */
	public function form_name( $form_id, $type ) {

		if ( 0 === absint( $form_id ) || ! $this->plugin_ready() || ! class_exists( FormRepository::class ) ) {
			return '';
		}

		return (string) FormRepository::get_name( absint( $form_id ), $type );
	}

	/**
	 * The WordPress account of a customer, through ProfilePress's own link
	 * (`ppress_customers.user_id`), or null when the customer has none.
	 *
	 * @param CustomerEntity|null $customer
	 *
	 * @return WP_User|null
	 */
	public function customer_user( $customer ) {

		if ( ! $customer instanceof CustomerEntity || ! $customer->exists() || 0 >= (int) $customer->get_user_id() ) {
			return null;
		}

		$user = $customer->get_wp_user();

		return $user instanceof WP_User && 0 < (int) $user->ID ? $user : null;
	}

	/**
	 * The WordPress account a subscription or order belongs to, through its customer
	 * (the record owner, Q1 a), or null. The trigger decides whether it may bind it.
	 *
	 * @param SubscriptionEntity|OrderEntity|null $record
	 *
	 * @return WP_User|null
	 */
	public function record_owner( $record ) {

		if ( ! $record instanceof SubscriptionEntity && ! $record instanceof OrderEntity ) {
			return null;
		}

		return $this->customer_user( $record->get_customer() );
	}

	/**
	 * Is the subscription the duplicate of a conflicting plan change? ProfilePress marks it
	 * `_plan_change_conflict`, then cancels and expires it at `shutdown`; its member keeps
	 * the plan the first change switched to.
	 *
	 * @param SubscriptionEntity $subscription
	 *
	 * @return bool
	 */
	public function is_plan_change_conflict( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity || ! $subscription->exists() ) {
			return false;
		}

		return ! empty( $subscription->get_meta( '_plan_change_conflict' ) );
	}

	/**
	 * Was this cancellation or expiry caused by a plan change? Asked while ProfilePress
	 * fires the hook (Profilepress_Subscription_Dispatcher). The duplicate of a
	 * conflicting change carries `_plan_change_conflict`. The old subscription of a
	 * completed change has a newer subscription of the same customer that names it in
	 * `_upgraded_from_sub_id` with `_plan_change_processed`, and ProfilePress takes its
	 * cancelled and expired emails off for the switch, so they are missing only then: a
	 * subscription an admin reactivates after a switch keeps the link, and its later
	 * cancellation or expiry is a real one.
	 *
	 * @param SubscriptionEntity $subscription
	 * @param string             $hook `ppress_subscription_cancelled` or `ppress_subscription_expired`.
	 *
	 * @return bool
	 */
	public function is_plan_change_event( $subscription, $hook ) {

		if ( $this->is_plan_change_conflict( $subscription ) ) {
			return true;
		}

		$email = 'ppress_subscription_cancelled' === $hook ? SubscriptionCancelledNotification::class : SubscriptionExpiredNotification::class;

		if ( ! class_exists( $email ) || false !== has_action( (string) $hook, array( $email::init(), 'dispatch_email' ) ) ) {
			return false;
		}

		return $this->is_switched_from( $subscription );
	}

	/**
	 * Has a newer subscription of the same customer been switched from this one?
	 *
	 * @param SubscriptionEntity $subscription
	 *
	 * @return bool
	 */
	private function is_switched_from( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity || ! $subscription->exists() || ! class_exists( SubscriptionRepository::class ) ) {
			return false;
		}

		$siblings = SubscriptionRepository::init()->retrieveBy(
			array(
				'customer_id' => absint( $subscription->get_customer_id() ),
				'number'      => 0,
			)
		);

		foreach ( (array) $siblings as $sibling ) {

			if ( ! $sibling instanceof SubscriptionEntity || absint( $sibling->get_id() ) === absint( $subscription->get_id() ) ) {
				continue;
			}

			if ( absint( $sibling->get_meta( '_upgraded_from_sub_id' ) ) === absint( $subscription->get_id() )
				&& 'true' === (string) $sibling->get_meta( '_plan_change_processed' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The subscription an event names: its row, or, when the row was deleted after the
	 * event in the same request (an admin deleting a subscription cancels it first),
	 * the object ProfilePress passed. Null when the hook passed no saved subscription.
	 *
	 * @param mixed $subscription
	 *
	 * @return SubscriptionEntity|null
	 */
	public function event_subscription( $subscription ) {

		if ( ! $subscription instanceof SubscriptionEntity || 0 === $this->positive_int( $subscription->get_id() ) ) {
			return null;
		}

		$saved = $this->subscription( $subscription->get_id() );

		return null === $saved ? $subscription : $saved;
	}

	/**
	 * Drop ProfilePress's 60-second cache of the customer's subscription lists (all of
	 * them, and the live ones with and without trials), so a check later in the same
	 * request reads the table. ProfilePress keys it on the lookup's arguments, with the
	 * customer ID as read from its row (a string) or as passed in (an integer).
	 *
	 * @param int $customer_id
	 *
	 * @return void
	 */
	public function flush_customer_subscriptions( $customer_id ) {

		$customer_id = absint( $customer_id );
		$live        = array( 'active', 'completed', 'cancelled' );

		foreach ( array( array(), $live, array_merge( $live, array( 'trialling' ) ) ) as $status ) {
			foreach ( array( (string) $customer_id, $customer_id ) as $id ) {
				wp_cache_delete(
					md5(
						(string) wp_json_encode(
							array(
								'number'      => 0,
								'customer_id' => $id,
								'status'      => $status,
							)
						)
					)
				);
			}
		}
	}

	/* -------------------------------------------------------------------------
	 * Tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * The shared tokens class.
	 *
	 * @return Profilepress_Tokens
	 */
	public function tokens() {
		return new Profilepress_Tokens( $this );
	}
}
