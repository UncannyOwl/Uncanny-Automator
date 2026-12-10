<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Geodirectory_User_Publishes_Listing
 *
 * The user is the listing's author, never whoever approved it, and only when
 * automator_can_bind_user() allows it. A logged-out submission binds nobody,
 * so it runs nothing.
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 *
 * @property Geodirectory_Helpers $item_helpers
 */
class Geodirectory_User_Publishes_Listing extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GEODIRECTORY_USER_PUBLISHES_LISTING', 'GEODIRECTORY' )
			->trigger_meta( 'GD_LISTING' )
			->hook( 'geodir_post_published', 10, 2 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		// The hook fires in the approver's session, not the author's.
		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected listing */
				esc_html_x( 'A user publishes {{a listing:%1$s}}', 'GeoDirectory', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user publishes {{a listing}}', 'GeoDirectory', 'uncanny-automator' ) );
	}

	/**
	 * @return array
	 */
	public function options() {
		return $this->item_helpers->trigger_listing_fields();
	}

	/**
	 * @param array $trigger
	 * @param array $tokens
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( $tokens, $this->item_helpers->listing_token_definitions( $trigger['meta']['GD_POST_TYPE'] ?? '' ) );
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		$post_id = $this->listing_id( $hook_args );

		if ( ! $this->item_helpers->matches_selection( $trigger, $post_id ) ) {
			return false;
		}

		$user_id = $this->item_helpers->bindable_user( $this->item_helpers->listing_author( $post_id ) );

		if ( 0 === $user_id ) {
			return false;
		}

		$this->set_user_id( $user_id );

		return true;
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {
		return $this->item_helpers->listing_token_values( $this->listing_id( $hook_args ), $trigger['meta']['GD_POST_TYPE'] ?? '' );
	}

	/**
	 * @param array $hook_args
	 *
	 * @return int
	 */
	private function listing_id( $hook_args ) {

		$gd_post = $hook_args[0] ?? null;

		return is_object( $gd_post ) ? absint( $gd_post->post_id ?? ( $gd_post->ID ?? 0 ) ) : 0;
	}
}
