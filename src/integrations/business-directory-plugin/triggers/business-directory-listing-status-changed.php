<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Business_Directory_Listing_Status_Changed
 *
 * Fires when a listing's internal status (`complete`, `expired`, …) changes;
 * the WordPress post status is a different thing. The expiration cron, gateway
 * callbacks and admin screens all change it, so the trigger is anonymous. The
 * listing's owner is bound as the record owner when bindable_owner_id() allows
 * it; otherwise the run keeps the framework's user.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Listing_Status_Changed extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BUSINESS_DIRECTORY_LISTING_STATUS_CHANGED', 'BUSINESS_DIRECTORY' )
			->trigger_meta( 'BD_LISTING_STATUS' )
			->trigger_type( 'anonymous' )
			->hook( 'wpbdp_listing_status_change', 10, 3 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected listing status */
				esc_html_x( "A listing's status changes to {{a status:%1\$s}}", 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( "A listing's status changes to {{a status}}", 'Business Directory Plugin', 'uncanny-automator' )
		);
	}

	/**
	 * Options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'New status', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'listing_statuses' ),
			),
		);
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
			$this->item_helpers->listing_token_definitions(),
			array(
				$this->item_helpers->token_def( 'BD_LISTING_OLD_STATUS', esc_html_x( 'Previous status', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
				$this->item_helpers->token_def( 'BD_LISTING_NEW_STATUS', esc_html_x( 'New status', 'Business Directory Plugin', 'uncanny-automator' ), 'text' ),
			)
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

		$listing_id = $this->item_helpers->listing_id_from( $hook_args[0] ?? 0 );
		$new_status = isset( $hook_args[2] ) && is_string( $hook_args[2] ) ? $hook_args[2] : '';
		$selected   = $this->item_helpers->required_meta_value( $trigger, $this->get_trigger_meta() );

		if ( 0 === $listing_id || '' === $new_status || null === $selected ) {
			return false;
		}

		if ( Business_Directory_Plugin_Helpers::ANY !== $selected && $selected !== $new_status ) {
			return false;
		}

		$owner_id = $this->item_helpers->bindable_owner_id( $listing_id );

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

		$listing_id = $this->item_helpers->listing_id_from( $hook_args[0] ?? 0 );

		return array_merge(
			$this->item_helpers->hydrate_listing_tokens( $listing_id ),
			array(
				'BD_LISTING_OLD_STATUS' => $this->item_helpers->listing_status_label( $hook_args[1] ?? '' ),
				'BD_LISTING_NEW_STATUS' => $this->item_helpers->listing_status_label( $hook_args[2] ?? '' ),
			)
		);
	}
}
