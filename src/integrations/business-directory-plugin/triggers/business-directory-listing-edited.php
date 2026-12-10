<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Business_Directory_Listing_Edited
 *
 * Fires when a listing is saved through the front-end edit form or
 * wpbdp_save_listing() with a listing id. The run belongs to the listing's
 * owner, bound as in "A user submits a listing"; an editor saving someone
 * else's listing does not fire it.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Listing_Edited extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BUSINESS_DIRECTORY_LISTING_EDITED', 'BUSINESS_DIRECTORY' )
			->trigger_meta( 'BD_LISTING' )
			->hook( 'wpbdp_edit_listing', 10, 1 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_is_pro( false );

		// Access-key edits, and a recipe updating a listing on a cron or
		// webhook run, have no session.
		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected directory listing */
				esc_html_x( 'A user edits {{a listing:%1$s}}', 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'A user edits {{a listing}}', 'Business Directory Plugin', 'uncanny-automator' )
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
				'label'           => esc_html_x( 'Listing', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_search_config( 'listings' ),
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
		$selected   = $this->item_helpers->required_meta_value( $trigger, $this->get_trigger_meta() );

		if ( 0 === $listing_id || null === $selected ) {
			return false;
		}

		if ( Business_Directory_Plugin_Helpers::ANY !== $selected && absint( $selected ) !== $listing_id ) {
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
