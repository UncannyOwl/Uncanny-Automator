<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Geodirectory_Review_Submitted
 *
 * The anonymous half of a new review, guests included, on the same
 * dispatcher event as "A user submits a review on {{a listing}}". A guest has
 * no user tokens, so the reviewer's name and email are the review tokens.
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 *
 * @property Geodirectory_Helpers $item_helpers
 */
class Geodirectory_Review_Submitted extends Trigger {

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GEODIRECTORY_REVIEW_SUBMITTED', 'GEODIRECTORY' )
			->trigger_meta( 'GD_LISTING' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_geodirectory_review_submitted', 10, 4 );
	}

	/**
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected listing */
				esc_html_x( 'A review is submitted on {{a listing:%1$s}}', 'GeoDirectory', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A review is submitted on {{a listing}}', 'GeoDirectory', 'uncanny-automator' ) );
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
		return $this->item_helpers->matches_selection( $trigger, absint( $hook_args[1] ?? 0 ) );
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
