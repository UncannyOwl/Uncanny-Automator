<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Business_Directory_Listing_Submitted
 *
 * Fires when a listing is created through the front-end submit form or
 * wpbdp_save_listing(). The run belongs to the listing's owner: the logged-in
 * user when they own it; with nobody logged in, the owner when it is not the
 * plugin's anonymous-listing owner and not an administrator.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Listing_Submitted extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BUSINESS_DIRECTORY_LISTING_SUBMITTED', 'BUSINESS_DIRECTORY' )
			->trigger_meta( 'BD_CATEGORY' )
			->hook( 'wpbdp_add_listing', 10, 1 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_pro( false );

		// A visitor who registers while submitting, and a recipe creating a
		// listing on a cron or webhook run, have no session.
		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected listing category */
				esc_html_x( 'A user submits a listing in {{a category:%1$s}}', 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'A user submits a listing in {{a category}}', 'Business Directory Plugin', 'uncanny-automator' )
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
				'label'           => esc_html_x( 'Category', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'categories' ),
			),
			array(
				'option_code'     => 'BD_FEE_PLAN',
				'label'           => esc_html_x( 'Fee plan', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => false,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'fee_plans' ),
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
		return array_merge( $tokens, $this->item_helpers->listing_token_definitions() );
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

		if ( 0 === $listing_id ) {
			return false;
		}

		$category = $this->item_helpers->required_meta_value( $trigger, $this->get_trigger_meta() );

		if ( ! $this->item_helpers->listing_matches_category( $listing_id, $category ) || ! $this->matches_fee_plan( $trigger, $listing_id ) ) {
			return false;
		}

		$user_id = $this->item_helpers->user_trigger_owner_id( $listing_id );

		if ( 0 === $user_id ) {
			return false;
		}

		$this->set_user_id( $user_id );

		return true;
	}

	/**
	 * The optional fee plan filter. Empty or "Any" does not narrow.
	 *
	 * @param array $trigger
	 * @param int   $listing_id
	 *
	 * @return bool
	 */
	private function matches_fee_plan( $trigger, $listing_id ) {

		$selected = isset( $trigger['meta']['BD_FEE_PLAN'] ) ? (string) $trigger['meta']['BD_FEE_PLAN'] : '';

		if ( '' === $selected || Business_Directory_Plugin_Helpers::ANY === $selected ) {
			return true;
		}

		$listing = $this->item_helpers->get_listing( $listing_id );

		if ( null === $listing ) {
			return false;
		}

		$this->item_helpers->clear_listing_cache();

		$plan = $listing->get_fee_plan();

		return is_object( $plan ) && absint( $selected ) === absint( $plan->fee_id );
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
		return $this->item_helpers->hydrate_listing_tokens(
			$this->item_helpers->listing_id_from( $hook_args[0] ?? 0 )
		);
	}
}
