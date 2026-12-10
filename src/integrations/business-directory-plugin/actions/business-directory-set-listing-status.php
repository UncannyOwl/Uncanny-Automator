<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Business_Directory_Set_Listing_Status
 *
 * Sets a listing's internal status with WPBDP_Listing::set_status(), which
 * returns nothing and skips an unchanged or unknown status, so the stored
 * status is read back afterwards. Expired first sets the expiration date to
 * now, as the plugin's own Expired bulk action does, so a later plan save does
 * not recalculate the listing back to complete. Complete is refused while the
 * expiration date has passed; every other status is a plain change.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Set_Listing_Status extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'BUSINESS_DIRECTORY' );
		$this->set_action_code( 'BUSINESS_DIRECTORY_SET_LISTING_STATUS' );
		$this->set_action_meta( 'BD_LISTING' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: The selected listing, 2: The selected listing status */
				esc_html_x( "Set {{a listing's:%1\$s}} status to {{a status:%2\$s}}", 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_action_meta(),
				'BD_LISTING_STATUS:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( "Set {{a listing's}} status to {{a status}}", 'Business Directory Plugin', 'uncanny-automator' )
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
				'option_code'           => $this->get_action_meta(),
				'label'                 => esc_html_x( 'Listing', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => true,
				'options'               => array(),
				'relevant_tokens'       => array(),
				'supports_custom_value' => true,
				'description'           => esc_html_x( 'Select a listing or insert a listing ID token.', 'Business Directory Plugin', 'uncanny-automator' ),
				'remote_data'           => $this->item_helpers->remote_data_search_config( 'listings_strict' ),
			),
			array(
				'option_code'     => 'BD_LISTING_STATUS',
				'label'           => esc_html_x( 'Status', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'description'     => esc_html_x( "Complete doesn't change the expiration date or publish the listing. A listing whose expiration date has passed can't be set to Complete; renew it instead.", 'Business Directory Plugin', 'uncanny-automator' ),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'listing_statuses_strict' ),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'BD_LISTING_ID'         => array(
				'name' => esc_html_x( 'Listing ID', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'int',
			),
			'BD_LISTING_OLD_STATUS' => array(
				'name' => esc_html_x( 'Previous status', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'text',
			),
			'BD_LISTING_NEW_STATUS' => array(
				'name' => esc_html_x( 'New status', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Process action.
	 *
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws Action_Error_Exception When the listing or the status is invalid, or the listing doesn't take the status.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$listing_input = trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );
		$listing_id    = $this->item_helpers->to_positive_id( $listing_input );
		$status        = trim( (string) ( $parsed['BD_LISTING_STATUS'] ?? '' ) );

		$listing = $this->item_helpers->get_listing( $listing_id );

		if ( null === $listing ) {
			/* translators: %s: The listing value */
			throw Action_Error_Exception::not_found( sprintf( esc_html_x( 'Listing "%s" was not found.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $listing_input ) ) );
		}

		$stati = $this->item_helpers->get_listing_stati();

		if ( ! isset( $stati[ $status ] ) ) {
			/* translators: %s: The requested listing status */
			throw Action_Error_Exception::validation_failed( sprintf( esc_html_x( '"%s" is not a valid listing status.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $status ) ) );
		}

		$old_status = (string) $listing->get_status();

		$this->apply_status( $listing, $listing_id, $status, $old_status );

		$this->hydrate_tokens(
			array(
				'BD_LISTING_ID'         => $listing_id,
				'BD_LISTING_OLD_STATUS' => $this->item_helpers->listing_status_label( $old_status ),
				'BD_LISTING_NEW_STATUS' => $this->item_helpers->listing_status_label( $status ),
			)
		);

		return true;
	}

	/**
	 * Write the status and confirm the listing holds it.
	 *
	 * @param \WPBDP_Listing $listing
	 * @param int            $listing_id
	 * @param string         $status
	 * @param string         $old_status
	 *
	 * @return void
	 * @throws Action_Error_Exception When the status can't be applied or doesn't hold.
	 */
	private function apply_status( $listing, $listing_id, $status, $old_status ) {

		// Business Directory never leaves a listing Complete with a passed
		// expiry: it completes a listing only after a renewal dates it.
		if ( 'complete' === $status && $this->expiry_has_passed( $listing ) ) {
			/* translators: %1$d: Listing ID */
			throw Action_Error_Exception::validation_failed( sprintf( esc_html_x( 'Listing %1$d’s expiration date has passed. Renew the listing instead of setting it to Complete.', 'Business Directory Plugin', 'uncanny-automator' ), absint( $listing_id ) ) );
		}

		if ( 'expired' === $status ) {
			$listing->update_plan( array( 'expiration_date' => current_time( 'mysql' ) ) );

			// update_plan() itself writes `expired`, without unpublishing the
			// listing or firing the plugin's hooks, when the clock passes the new
			// date before its own check; set_status() would then skip the change.
			if ( 'expired' !== $old_status && 'expired' === (string) $listing->get_status( false, false ) ) {
				/* translators: %d: Listing ID */
				throw Action_Error_Exception::execution_failed( sprintf( esc_html_x( 'Listing %d was marked expired by Business Directory without its expiry steps: the listing was not unpublished and no expiry notifications were sent.', 'Business Directory Plugin', 'uncanny-automator' ), absint( $listing_id ) ) );
			}
		}

		$listing->set_status( $status );

		$stored = (string) $listing->get_status( false, false );

		if ( $stored !== $status ) {
			/* translators: 1: Listing ID, 2: The requested status, 3: The status the listing has */
			throw Action_Error_Exception::execution_failed( sprintf( esc_html_x( 'Listing %1$d could not be set to "%2$s"; its status is "%3$s".', 'Business Directory Plugin', 'uncanny-automator' ), absint( $listing_id ), esc_html( $this->item_helpers->listing_status_label( $status ) ), esc_html( $this->item_helpers->listing_status_label( $stored ) ) ) );
		}
	}

	/**
	 * Whether the plan's expiration date has passed, by the test
	 * update_plan() uses. No plan or no expiry is never passed.
	 *
	 * @param \WPBDP_Listing $listing
	 *
	 * @return bool
	 */
	private function expiry_has_passed( $listing ) {

		$plan       = $listing->get_fee_plan();
		$expiration = is_object( $plan ) && ! empty( $plan->expiration_date ) ? (string) $plan->expiration_date : '';

		return '' !== $expiration && strtotime( $expiration ) < current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Business Directory compares its site-time expiry this way.
	}
}
