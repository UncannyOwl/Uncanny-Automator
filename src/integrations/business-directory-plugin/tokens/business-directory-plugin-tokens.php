<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use WP_Post;

/**
 * Class Business_Directory_Plugin_Tokens
 *
 * The listing and payment token groups every Business Directory trigger shares,
 * as define/hydrate pairs. Hydration always returns the full keyset, with empty
 * values when the listing or payment is missing.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 */
class Business_Directory_Plugin_Tokens {

	/**
	 * Form field associations that are already first-class tokens (or carry no
	 * value of their own), so they get no per-field token.
	 *
	 * @var string[]
	 */
	const CORE_ASSOCIATIONS = array( 'title', 'content', 'excerpt', 'category', 'tags' );

	/**
	 * The integration helper, for its plugin readers.
	 *
	 * @var Business_Directory_Plugin_Helpers
	 */
	private $helpers;

	/**
	 * @param Business_Directory_Plugin_Helpers $helpers
	 */
	public function __construct( Business_Directory_Plugin_Helpers $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * Listing token definitions, including one token per custom form field.
	 *
	 * @return array
	 */
	public function listing_tokens() {

		$tokens = array(
			$this->helpers->token_def( 'BD_LISTING_ID', esc_html_x( 'Listing ID', 'Business Directory Plugin', 'uncanny-automator' ), 'int' ),
			$this->helpers->token_def( 'BD_LISTING_TITLE', esc_html_x( 'Listing title', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_URL', esc_html_x( 'Listing URL', 'Business Directory Plugin', 'uncanny-automator' ), 'url' ),
			$this->helpers->token_def( 'BD_LISTING_CONTENT', esc_html_x( 'Listing description', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_EXCERPT', esc_html_x( 'Listing short description', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_AUTHOR_ID', esc_html_x( 'Listing owner ID', 'Business Directory Plugin', 'uncanny-automator' ), 'int' ),
			$this->helpers->token_def( 'BD_LISTING_AUTHOR_EMAIL', esc_html_x( 'Listing owner email', 'Business Directory Plugin', 'uncanny-automator' ), 'email' ),
			$this->helpers->token_def( 'BD_LISTING_CATEGORIES', esc_html_x( 'Listing categories', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_TAGS', esc_html_x( 'Listing tags', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_STATUS', esc_html_x( 'Listing status', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_POST_STATUS', esc_html_x( 'Listing post status', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_FEE_PLAN', esc_html_x( 'Listing fee plan', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_LISTING_EXPIRATION_DATE', esc_html_x( 'Listing expiration date', 'Business Directory Plugin', 'uncanny-automator' ), 'date' ),
		);

		foreach ( $this->custom_fields() as $field ) {
			$tokens[] = $this->helpers->token_def(
				'BD_FIELD_' . absint( $field->get_id() ),
				$this->helpers->field_label( $field ),
				'text'
			);
		}

		return $tokens;
	}

	/**
	 * Listing token values.
	 *
	 * The plan row is cached for five minutes, and some plugin writers (renew()
	 * before 6.4.28, set_status()) leave the cache stale, so it is cleared
	 * before the plan and expiry are read.
	 *
	 * @param int $listing_id
	 *
	 * @return array
	 */
	public function hydrate_listing_tokens( $listing_id ) {

		$listing_id = absint( $listing_id );
		$post       = $listing_id ? get_post( $listing_id ) : null;

		if ( ! $post instanceof WP_Post ) {
			return $this->empty_keyset( $this->listing_tokens() );
		}

		$this->helpers->clear_listing_cache();

		$listing   = $this->helpers->get_listing( $listing_id );
		$author_id = absint( $post->post_author );
		$author    = $author_id ? get_userdata( $author_id ) : false;
		$plan      = is_object( $listing ) ? $listing->get_fee_plan() : false;

		$values = array(
			'BD_LISTING_ID'              => $listing_id,
			'BD_LISTING_TITLE'           => $this->helpers->plain_text( $post->post_title ),
			'BD_LISTING_URL'             => (string) get_permalink( $listing_id ),
			'BD_LISTING_CONTENT'         => $post->post_content,
			'BD_LISTING_EXCERPT'         => $post->post_excerpt,
			'BD_LISTING_AUTHOR_ID'       => $author_id ? $author_id : '',
			'BD_LISTING_AUTHOR_EMAIL'    => $author ? $author->user_email : '',
			'BD_LISTING_CATEGORIES'      => $this->term_names( $listing_id, Business_Directory_Plugin_Helpers::TAX_CATEGORY ),
			'BD_LISTING_TAGS'            => $this->term_names( $listing_id, Business_Directory_Plugin_Helpers::TAX_TAG ),
			'BD_LISTING_STATUS'          => is_object( $listing ) ? $this->helpers->listing_status_label( $listing->get_status() ) : '',
			'BD_LISTING_POST_STATUS'     => $post->post_status,
			'BD_LISTING_FEE_PLAN'        => is_object( $plan ) && isset( $plan->fee_label ) ? (string) $plan->fee_label : '',
			'BD_LISTING_EXPIRATION_DATE' => is_object( $plan ) && ! empty( $plan->expiration_date ) ? (string) $plan->expiration_date : '',
		);

		foreach ( $this->custom_fields() as $field ) {
			$values[ 'BD_FIELD_' . absint( $field->get_id() ) ] = $this->field_value_as_text( $field, $listing_id );
		}

		return $values;
	}

	/**
	 * Payment token definitions.
	 *
	 * @return array
	 */
	public function payment_tokens() {
		return array(
			$this->helpers->token_def( 'BD_PAYMENT_ID', esc_html_x( 'Payment ID', 'Business Directory Plugin', 'uncanny-automator' ), 'int' ),
			$this->helpers->token_def( 'BD_PAYMENT_AMOUNT', esc_html_x( 'Payment amount', 'Business Directory Plugin', 'uncanny-automator' ), 'float' ),
			$this->helpers->token_def( 'BD_PAYMENT_CURRENCY', esc_html_x( 'Payment currency', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYMENT_TYPE', esc_html_x( 'Payment type', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYMENT_STATUS', esc_html_x( 'Payment status', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYMENT_GATEWAY', esc_html_x( 'Payment gateway', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYMENT_GATEWAY_TX_ID', esc_html_x( 'Gateway transaction ID', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYER_EMAIL', esc_html_x( 'Payer email', 'Business Directory Plugin', 'uncanny-automator' ), 'email' ),
			$this->helpers->token_def( 'BD_PAYER_FIRST_NAME', esc_html_x( 'Payer first name', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYER_LAST_NAME', esc_html_x( 'Payer last name', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			$this->helpers->token_def( 'BD_PAYMENT_CREATED_AT', esc_html_x( 'Payment date', 'Business Directory Plugin', 'uncanny-automator' ), 'date' ),
		);
	}

	/**
	 * Payment token values from a WPBDP_Payment model.
	 *
	 * @param object $payment
	 *
	 * @return array
	 */
	public function hydrate_payment_tokens( $payment ) {

		if ( ! is_object( $payment ) ) {
			return $this->empty_keyset( $this->payment_tokens() );
		}

		return array(
			'BD_PAYMENT_ID'            => absint( $this->helpers->payment_attr( $payment, 'id' ) ),
			'BD_PAYMENT_AMOUNT'        => (float) $this->helpers->payment_attr( $payment, 'amount' ),
			'BD_PAYMENT_CURRENCY'      => $this->helpers->payment_attr( $payment, 'currency_code' ),
			'BD_PAYMENT_TYPE'          => $this->helpers->payment_attr( $payment, 'payment_type' ),
			'BD_PAYMENT_STATUS'        => $this->helpers->payment_status_label( $this->helpers->payment_attr( $payment, 'status' ) ),
			'BD_PAYMENT_GATEWAY'       => $this->helpers->payment_attr( $payment, 'gateway' ),
			'BD_PAYMENT_GATEWAY_TX_ID' => $this->helpers->payment_attr( $payment, 'gateway_tx_id' ),
			'BD_PAYER_EMAIL'           => $this->helpers->payment_attr( $payment, 'payer_email' ),
			'BD_PAYER_FIRST_NAME'      => $this->helpers->payment_attr( $payment, 'payer_first_name' ),
			'BD_PAYER_LAST_NAME'       => $this->helpers->payment_attr( $payment, 'payer_last_name' ),
			'BD_PAYMENT_CREATED_AT'    => $this->helpers->payment_created_at( $payment ),
		);
	}

	/**
	 * The form fields that get a per-field token.
	 *
	 * @return \WPBDP_Form_Field[]
	 */
	private function custom_fields() {

		$fields = array();

		foreach ( $this->helpers->get_form_fields() as $field ) {
			if ( ! in_array( $field->get_association(), self::CORE_ASSOCIATIONS, true ) ) {
				$fields[] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Comma-separated term names for a listing.
	 *
	 * @param int    $listing_id
	 * @param string $taxonomy
	 *
	 * @return string
	 */
	private function term_names( $listing_id, $taxonomy ) {

		$terms = wp_get_post_terms( absint( $listing_id ), $taxonomy, array( 'fields' => 'names' ) );

		return is_wp_error( $terms ) ? '' : implode( ', ', array_map( array( $this->helpers, 'plain_text' ), $terms ) );
	}

	/**
	 * A custom field's stored value as text; arrays are joined with ", ".
	 *
	 * @param \WPBDP_Form_Field $field
	 * @param int               $listing_id
	 *
	 * @return string
	 */
	private function field_value_as_text( $field, $listing_id ) {

		$value = $field->value( absint( $listing_id ) );

		if ( is_array( $value ) ) {
			return implode( ', ', array_filter( array_map( 'strval', $value ), 'strlen' ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Every token id in a definition list, mapped to an empty string.
	 *
	 * @param array $definitions
	 *
	 * @return array
	 */
	private function empty_keyset( $definitions ) {
		return array_fill_keys( wp_list_pluck( $definitions, 'tokenId' ), '' );
	}
}
