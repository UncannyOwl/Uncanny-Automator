<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Geodirectory_User_Submits_Review
 *
 * The user half of a new review, fired by Geodirectory_Review_Dispatcher. The
 * user is the comment's author when automator_can_bind_user() allows it; a
 * guest review runs only "A review is submitted on {{a listing}}".
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 *
 * @property Geodirectory_Helpers $item_helpers
 */
class Geodirectory_User_Submits_Review extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GEODIRECTORY_USER_SUBMITS_REVIEW', 'GEODIRECTORY' )
			->trigger_meta( 'GD_LISTING' )
			->hook( 'automator_geodirectory_review_submitted', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		// A moderator can create a review for another user over REST, and an
		// admin edit can add a first rating to another user's comment.
		$this->set_is_login_required( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected listing */
				esc_html_x( 'A user submits a review on {{a listing:%1$s}}', 'GeoDirectory', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A user submits a review on {{a listing}}', 'GeoDirectory', 'uncanny-automator' ) );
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
		return array_merge(
			$tokens,
			$this->item_helpers->listing_token_definitions( $trigger['meta']['GD_POST_TYPE'] ?? '' ),
			$this->item_helpers->review_token_definitions()
		);
	}

	/**
	 * @param array $trigger
	 * @param array $hook_args
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		if ( ! $this->item_helpers->matches_selection( $trigger, absint( $hook_args[1] ?? 0 ) ) ) {
			return false;
		}

		$user_id = $this->item_helpers->bindable_user( $hook_args[3] ?? 0 );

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
		return array_merge(
			$this->item_helpers->listing_token_values( absint( $hook_args[1] ?? 0 ), $trigger['meta']['GD_POST_TYPE'] ?? '' ),
			$this->item_helpers->review_token_values( absint( $hook_args[0] ?? 0 ), $hook_args[2] ?? 0 )
		);
	}
}
