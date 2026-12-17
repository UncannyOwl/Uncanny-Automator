<?php

namespace Uncanny_Automator\Integrations\Profilepress;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Profilepress_Order_Completed
 *
 * "A user completes an order for {{a plan}}": a new order, a renewal, an upgrade or
 * a downgrade (the Order type token). ProfilePress fires the hook without checking
 * its save, so the order is re-read and must be completed. Runs as the order's
 * customer (R1, Q1 a).
 *
 * @package Uncanny_Automator\Integrations\Profilepress
 *
 * @property Profilepress_Helpers $item_helpers
 *
 * @since 8.3.0
 */
class Profilepress_Order_Completed extends Trigger {

	/**
	 * Request-scoped de-dupe, keyed "{order_id}:{trigger ID}".
	 *
	 * @var array<string,bool>
	 */
	private static $fired = array();

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'PROFILEPRESS_ORDER_COMPLETED', 'PROFILEPRESS' )
			->trigger_meta( 'PROFILEPRESS_PLAN' )
			->hook( 'ppress_order_completed', 10, 1 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The plan */
				esc_html_x( 'A user completes an order for {{a plan:%1$s}}', 'ProfilePress', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user completes an order for {{a plan}}', 'ProfilePress', 'uncanny-automator' ) );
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
		return array_merge( $tokens, $this->item_helpers->tokens()->order_definitions() );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$order = $this->item_helpers->hook_order( $hook_args[0] ?? null );

		if ( null === $order || 'completed' !== (string) $order->status ) {
			return false;
		}

		if ( ! $this->item_helpers->matches_plan( $this->item_helpers->selected_value( $trigger, $this->get_trigger_meta() ), $order->get_plan_id() ) ) {
			return false;
		}

		// Record owner (R1, Q1 a): the customer's own account, never another administrator.
		$user = $this->item_helpers->record_owner( $order );

		if ( null === $user || ! automator_can_bind_user( $user ) ) {
			return false;
		}

		$key = absint( $order->get_id() ) . ':' . absint( $trigger['ID'] ?? 0 );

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
		return $this->item_helpers->tokens()->order_values( $this->item_helpers->hook_order( $hook_args[0] ?? null ) );
	}
}
