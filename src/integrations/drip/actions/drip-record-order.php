<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Writes;

/**
 * Record an order's activity on a Drip subscriber (Drip's shopper activity:
 * placed, updated, paid, fulfilled, refunded, cancelled), on
 * `/v3/drip/record-order`. A refund is this action with Refunded and a refund
 * amount.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 * @property Drip_Api_Caller $api
 */
class Drip_Record_Order extends \Uncanny_Automator\Recipe\App_Action {

	// A /v3 write the platform takes as a job yields no tokens: its completion only finishes the step.
	use \Uncanny_Automator\Recipe\Background_Job_Without_Tokens;

	use App_V3_Route_Writes;

	/** The most items Drip takes on one order. */
	const MAX_ITEMS = 100;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'DRIP' );
		$this->set_action_code( 'DRIP_RECORD_ORDER' );
		$this->set_action_meta( 'DRIP_ORDER_ID' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/drip/' ) );
		$this->set_readable_sentence( esc_html_x( 'Record {{an order}} for {{a subscriber}}', 'Drip', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: order ID, %2$s: email
				esc_html_x( 'Record {{an order:%1$s}} for {{a subscriber:%2$s}}', 'Drip', 'uncanny-automator' ),
				$this->get_action_meta(),
				'EMAIL:' . $this->get_action_meta()
			)
		);
	}

	/**
	 * The order's actions: the label, and Drip's value.
	 *
	 * @return array<string, string>
	 */
	private static function order_actions() {
		return array(
			'placed'    => esc_html_x( 'Placed', 'Drip', 'uncanny-automator' ),
			'updated'   => esc_html_x( 'Updated', 'Drip', 'uncanny-automator' ),
			'paid'      => esc_html_x( 'Paid', 'Drip', 'uncanny-automator' ),
			'fulfilled' => esc_html_x( 'Fulfilled', 'Drip', 'uncanny-automator' ),
			'refunded'  => esc_html_x( 'Refunded', 'Drip', 'uncanny-automator' ),
			'canceled'  => esc_html_x( 'Cancelled', 'Drip', 'uncanny-automator' ),
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {

		$actions = array();
		foreach ( self::order_actions() as $value => $text ) {
			$actions[] = array(
				'text'  => $text,
				'value' => $value,
			);
		}

		return array(
			$this->helpers->get_account_option_config(),
			$this->helpers->get_email_option_config(),
			array(
				'option_code'           => 'DRIP_ORDER_ACTION',
				'label'                 => esc_html_x( 'Order action', 'Drip', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'default_value'         => 'placed',
				'options'               => $actions,
				'supports_custom_value' => false,
				'options_show_id'       => false,
			),
			$this->text_field( $this->get_action_meta(), esc_html_x( 'Order ID', 'Drip', 'uncanny-automator' ), true, esc_html_x( "Your store's ID for the order. Recording the same ID again updates the order.", 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_PUBLIC_ID', esc_html_x( 'Order number', 'Drip', 'uncanny-automator' ), false, esc_html_x( 'The number the customer sees, when it differs from the order ID.', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_GRAND_TOTAL', esc_html_x( 'Grand total', 'Drip', 'uncanny-automator' ), true ),
			$this->text_field( 'DRIP_ORDER_TOTAL_DISCOUNTS', esc_html_x( 'Discounts', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_TOTAL_TAXES', esc_html_x( 'Taxes', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_TOTAL_FEES', esc_html_x( 'Fees', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_TOTAL_SHIPPING', esc_html_x( 'Shipping', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_REFUND_AMOUNT', esc_html_x( 'Refund amount', 'Drip', 'uncanny-automator' ), false, esc_html_x( 'Required when the order action is Refunded.', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_CURRENCY', esc_html_x( 'Currency', 'Drip', 'uncanny-automator' ), false, esc_html_x( 'Three capital letters, for example USD.', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_OCCURRED_AT', esc_html_x( 'Order date', 'Drip', 'uncanny-automator' ), false, esc_html_x( 'Leave empty for now.', 'Drip', 'uncanny-automator' ) ),
			$this->text_field( 'DRIP_ORDER_URL', esc_html_x( 'Order URL', 'Drip', 'uncanny-automator' ) ),
			array(
				'option_code'           => 'DRIP_ORDER_INITIAL_STATUS',
				'label'                 => esc_html_x( 'Subscriber status', 'Drip', 'uncanny-automator' ),
				'description'           => esc_html_x( 'The status a person new to Drip gets.', 'Drip', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => false,
				'default_value'         => '',
				'supports_custom_value' => false,
				'options_show_id'       => false,
				'options'               => array(
					array(
						'text'  => esc_html_x( 'Leave as Drip decides', 'Drip', 'uncanny-automator' ),
						'value' => '',
					),
					array(
						'text'  => esc_html_x( 'Active', 'Drip', 'uncanny-automator' ),
						'value' => 'active',
					),
					array(
						'text'  => esc_html_x( 'Unsubscribed', 'Drip', 'uncanny-automator' ),
						'value' => 'unsubscribed',
					),
				),
			),
			array(
				'option_code'       => 'DRIP_ORDER_ITEMS',
				'label'             => esc_html_x( 'Items', 'Drip', 'uncanny-automator' ),
				'description'       => esc_html_x( 'Up to 100.', 'Drip', 'uncanny-automator' ),
				'input_type'        => 'repeater',
				'relevant_tokens'   => array(),
				'required'          => false,
				'add_row_button'    => esc_html_x( 'Add item', 'Drip', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove item', 'Drip', 'uncanny-automator' ),
				'fields'            => array(
					$this->text_field( 'ITEM_NAME', esc_html_x( 'Name', 'Drip', 'uncanny-automator' ), true ),
					$this->text_field( 'ITEM_PRODUCT_ID', esc_html_x( 'Product ID', 'Drip', 'uncanny-automator' ) ),
					$this->text_field( 'ITEM_SKU', esc_html_x( 'SKU', 'Drip', 'uncanny-automator' ) ),
					$this->text_field( 'ITEM_PRICE', esc_html_x( 'Price', 'Drip', 'uncanny-automator' ) ),
					$this->text_field( 'ITEM_QUANTITY', esc_html_x( 'Quantity', 'Drip', 'uncanny-automator' ) ),
					$this->text_field( 'ITEM_TOTAL', esc_html_x( 'Total', 'Drip', 'uncanny-automator' ) ),
					$this->text_field( 'ITEM_PRODUCT_URL', esc_html_x( 'Product URL', 'Drip', 'uncanny-automator' ) ),
				),
			),
		);
	}

	/**
	 * A text field that takes tokens.
	 *
	 * @param string $code        The option code.
	 * @param string $label       The label.
	 * @param bool   $required    Whether it is required.
	 * @param string $description The description.
	 *
	 * @return array
	 */
	private function text_field( $code, $label, $required = false, $description = '' ) {
		$field = array(
			'option_code'     => $code,
			'label'           => $label,
			'input_type'      => 'text',
			'required'        => $required,
			'supports_tokens' => true,
		);

		if ( '' !== $description ) {
			$field['description'] = $description;
		}

		return $field;
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws \Exception If the API request fails.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$account = $this->helpers->account_from_parsed( $parsed );
		$order   = array(
			'email'       => $this->helpers->validate_email( $parsed['EMAIL'] ?? '' ),
			'action'      => $this->order_action( $parsed ),
			'order_id'    => $this->helpers->required_from_parsed( $parsed, $this->get_action_meta(), esc_html_x( 'Order ID', 'Drip', 'uncanny-automator' ) ),
			'grand_total' => $this->helpers->amount_from( $this->helpers->required_from_parsed( $parsed, 'DRIP_ORDER_GRAND_TOTAL', esc_html_x( 'Grand total', 'Drip', 'uncanny-automator' ) ), esc_html_x( 'Grand total', 'Drip', 'uncanny-automator' ) ),
		);

		$order = array_merge( $order, $this->optional_fields( $parsed ) );

		if ( 'refunded' === $order['action'] && ! isset( $order['refund_amount'] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Refund amount is required when the order action is Refunded.', 'Drip', 'uncanny-automator' ) );
		}

		$items = $this->items( $this->helpers->repeater_rows( $action_data, 'DRIP_ORDER_ITEMS', $recipe_id, $user_id, $args ) );
		if ( array() !== $items ) {
			$order['items'] = $items;
		}

		// A /v3 write the platform takes as a background job is recorded, and the step waits for it.
		$this->deferred( $this->api->record_order( $order, $action_data, $account ) );

		return true;
	}

	/**
	 * The order's action, one Drip takes.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string
	 * @throws Action_Error_Exception When it is none of them.
	 */
	private function order_action( $parsed ) {
		$action = is_scalar( $parsed['DRIP_ORDER_ACTION'] ?? null ) ? strtolower( trim( (string) $parsed['DRIP_ORDER_ACTION'] ) ) : '';
		$action = '' === $action ? 'placed' : $action;

		if ( ! array_key_exists( $action, self::order_actions() ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s The order action. */
					esc_html_x( '"%s" is not an order action Drip takes.', 'Drip', 'uncanny-automator' ),
					esc_html( $action )
				)
			);
		}

		return $action;
	}

	/**
	 * The optional fields that are filled, as Drip takes them.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When one is filled with a value Drip refuses.
	 */
	private function optional_fields( $parsed ) {

		$value  = static function ( $code ) use ( $parsed ) {
			return is_scalar( $parsed[ $code ] ?? null ) ? trim( (string) $parsed[ $code ] ) : '';
		};
		$fields = array();

		if ( '' !== $value( 'DRIP_ORDER_PUBLIC_ID' ) ) {
			$fields['order_public_id'] = $value( 'DRIP_ORDER_PUBLIC_ID' );
		}

		$amounts = array(
			'DRIP_ORDER_TOTAL_DISCOUNTS' => array( 'total_discounts', esc_html_x( 'Discounts', 'Drip', 'uncanny-automator' ) ),
			'DRIP_ORDER_TOTAL_TAXES'     => array( 'total_taxes', esc_html_x( 'Taxes', 'Drip', 'uncanny-automator' ) ),
			'DRIP_ORDER_TOTAL_FEES'      => array( 'total_fees', esc_html_x( 'Fees', 'Drip', 'uncanny-automator' ) ),
			'DRIP_ORDER_TOTAL_SHIPPING'  => array( 'total_shipping', esc_html_x( 'Shipping', 'Drip', 'uncanny-automator' ) ),
			'DRIP_ORDER_REFUND_AMOUNT'   => array( 'refund_amount', esc_html_x( 'Refund amount', 'Drip', 'uncanny-automator' ) ),
		);
		foreach ( $amounts as $code => $field ) {
			if ( '' !== $value( $code ) ) {
				$fields[ $field[0] ] = $this->helpers->amount_from( $value( $code ), $field[1] );
			}
		}

		$currency = strtoupper( $value( 'DRIP_ORDER_CURRENCY' ) );
		if ( '' !== $currency ) {
			if ( 1 !== preg_match( '/\A[A-Z]{3}\z/', $currency ) ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'Currency must be three letters, for example USD.', 'Drip', 'uncanny-automator' ) );
			}
			$fields['currency'] = $currency;
		}

		if ( '' !== $value( 'DRIP_ORDER_OCCURRED_AT' ) ) {
			$fields['occurred_at'] = $this->helpers->date_from( $value( 'DRIP_ORDER_OCCURRED_AT' ), esc_html_x( 'Order date', 'Drip', 'uncanny-automator' ) );
		}

		if ( '' !== $value( 'DRIP_ORDER_URL' ) ) {
			$fields['order_url'] = esc_url_raw( $value( 'DRIP_ORDER_URL' ) );
		}

		if ( in_array( $value( 'DRIP_ORDER_INITIAL_STATUS' ), array( 'active', 'unsubscribed' ), true ) ) {
			$fields['initial_status'] = $value( 'DRIP_ORDER_INITIAL_STATUS' );
		}

		return $fields;
	}

	/**
	 * The order's items, as Drip takes them.
	 *
	 * @param array<int, array<string, string>> $rows The repeater's rows.
	 *
	 * @return array[]
	 * @throws Action_Error_Exception When an item has no name, a number Drip refuses, or there are too many.
	 */
	private function items( array $rows ) {

		if ( self::MAX_ITEMS < count( $rows ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Drip takes up to 100 items on one order.', 'Drip', 'uncanny-automator' ) );
		}

		$items = array();
		foreach ( $rows as $row ) {
			$items[] = $this->item( $row );
		}

		return $items;
	}

	/**
	 * One item, as Drip takes it.
	 *
	 * @param array<string, string> $row The repeater's row.
	 *
	 * @return array
	 * @throws Action_Error_Exception When it has no name or a number Drip refuses.
	 */
	private function item( array $row ) {

		$name = $row['ITEM_NAME'] ?? '';
		if ( '' === $name ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Each item needs a name.', 'Drip', 'uncanny-automator' ) );
		}

		$item = array( 'name' => $name );

		foreach ( array(
			'ITEM_PRODUCT_ID' => 'product_id',
			'ITEM_SKU'        => 'sku',
		) as $cell => $key ) {
			if ( '' !== ( $row[ $cell ] ?? '' ) ) {
				$item[ $key ] = $row[ $cell ];
			}
		}

		foreach ( array(
			'ITEM_PRICE' => array( 'price', esc_html_x( 'Price', 'Drip', 'uncanny-automator' ) ),
			'ITEM_TOTAL' => array( 'total', esc_html_x( 'Total', 'Drip', 'uncanny-automator' ) ),
		) as $cell => $field ) {
			if ( '' !== ( $row[ $cell ] ?? '' ) ) {
				$item[ $field[0] ] = $this->helpers->amount_from( $row[ $cell ], $field[1] );
			}
		}

		$quantity = $row['ITEM_QUANTITY'] ?? '';
		if ( '' !== $quantity ) {
			if ( 1 !== preg_match( '/\A[1-9]\d{0,8}\z/', $quantity ) ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'Quantity must be a whole number of 1 or more.', 'Drip', 'uncanny-automator' ) );
			}
			$item['quantity'] = (int) $quantity;
		}

		if ( '' !== ( $row['ITEM_PRODUCT_URL'] ?? '' ) ) {
			$item['product_url'] = esc_url_raw( $row['ITEM_PRODUCT_URL'] );
		}

		return $item;
	}
}
