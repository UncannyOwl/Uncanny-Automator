<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App\Recipe_Runner\Services\Error_Code;
use Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error;
use Uncanny_Automator\Recipe\Action;
use WP_Post;

/**
 * Class Business_Directory_Update_Listing
 *
 * Saves a listing with wpbdp_save_listing() and its listing id. That function
 * is a full overwrite, not a partial update: a missing title becomes
 * "Untitled Listing", a missing author the logged-in user, a missing status
 * the plugin's edit status, missing categories are removed, images not passed
 * back are deleted, and a missing expiration date clears the expiry. So every
 * current value is passed back unless the action changes it, and
 * `append_images` is always set.
 *
 * The save writes the post with wp_insert_post(), which unslashes the title,
 * description and short description, so they are slashed first. That write
 * also takes only the fields the plugin handles, and WordPress resets the
 * rest of an existing post: the password, the dates, comments and pings, the
 * parent and the menu order. A `wp_insert_post_data` filter puts the
 * listing's own values back for that write, as wp_update_post() would.
 *
 * Before the save the action runs the expiry check of the wp-admin listing
 * save, so a listing whose expiry has passed expires the plugin's way. The
 * save's update_plan() would write `expired` silently for a passed date.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Update_Listing extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'BUSINESS_DIRECTORY' );
		$this->set_action_code( 'BUSINESS_DIRECTORY_UPDATE_LISTING' );
		$this->set_action_meta( 'BD_LISTING' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The selected directory listing */
				esc_html_x( 'Update {{a listing:%1$s}}', 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Update {{a listing}}', 'Business Directory Plugin', 'uncanny-automator' ) );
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
				'option_code'     => 'BD_LISTING_TITLE',
				'label'           => esc_html_x( 'Title', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to keep the current value.', 'Business Directory Plugin', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'BD_LISTING_CONTENT',
				'label'       => esc_html_x( 'Description', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'  => 'textarea',
				'required'    => false,
				'description' => esc_html_x( 'Leave empty to keep the current value.', 'Business Directory Plugin', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'BD_LISTING_EXCERPT',
				'label'       => esc_html_x( 'Short description', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'  => 'textarea',
				'required'    => false,
				'description' => esc_html_x( 'Leave empty to keep the current value.', 'Business Directory Plugin', 'uncanny-automator' ),
			),
			array(
				'option_code'              => 'BD_CATEGORY',
				'label'                    => esc_html_x( 'Categories', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'               => 'select',
				'required'                 => false,
				'supports_multiple_values' => true,
				'options'                  => array(),
				'relevant_tokens'          => array(),
				'description'              => esc_html_x( 'Replaces the current categories. Leave empty to keep them.', 'Business Directory Plugin', 'uncanny-automator' ),
				'remote_data'              => $this->item_helpers->remote_data_load_config( 'categories_strict' ),
			),
			array(
				'option_code'     => 'BD_LISTING_TAGS',
				'label'           => esc_html_x( 'Tags', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'A comma-separated list of tags. Replaces the current tags. Leave empty to keep them.', 'Business Directory Plugin', 'uncanny-automator' ),
			),
			array(
				'option_code'           => 'BD_POST_STATUS',
				'label'                 => esc_html_x( 'Status', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => false,
				'relevant_tokens'       => array(),
				'supports_custom_value' => false,
				'options'               => array_merge(
					array(
						array(
							'text'  => esc_html_x( 'Keep the current status', 'Business Directory Plugin', 'uncanny-automator' ),
							'value' => '',
						),
					),
					$this->item_helpers->post_status_options()
				),
			),
			array(
				'option_code'       => 'BD_LISTING_FIELDS',
				'input_type'        => 'repeater',
				'label'             => esc_html_x( 'Custom fields', 'Business Directory Plugin', 'uncanny-automator' ),
				'description'       => esc_html_x( 'Values for the directory form fields. Leave a value empty to keep the current one.', 'Business Directory Plugin', 'uncanny-automator' ),
				'required'          => false,
				'relevant_tokens'   => array(),
				'add_row_button'    => esc_html_x( 'Add pair', 'Business Directory Plugin', 'uncanny-automator' ),
				'remove_row_button' => esc_html_x( 'Remove pair', 'Business Directory Plugin', 'uncanny-automator' ),
				'hide_actions'      => true,
				'default_value'     => array(
					array(
						'BD_FIELD_ID'    => '',
						'BD_FIELD'       => '',
						'BD_FIELD_VALUE' => '',
					),
				),
				'fields'            => array(
					array(
						'option_code' => 'BD_FIELD_ID',
						'label'       => esc_html_x( 'Field ID', 'Business Directory Plugin', 'uncanny-automator' ),
						'input_type'  => 'text',
						'required'    => true,
						'read_only'   => true,
						'is_hidden'   => true,
						'options'     => array(),
					),
					array(
						'option_code' => 'BD_FIELD',
						'label'       => esc_html_x( 'Field', 'Business Directory Plugin', 'uncanny-automator' ),
						'input_type'  => 'text',
						'required'    => true,
						'read_only'   => true,
						'options'     => array(),
					),
					array(
						'option_code' => 'BD_FIELD_VALUE',
						'label'       => esc_html_x( 'Value', 'Business Directory Plugin', 'uncanny-automator' ),
						'input_type'  => 'text',
						'required'    => false,
						'tokens'      => true,
						'options'     => array(),
					),
				),
				'remote_data'       => $this->item_helpers->remote_data_with_mapping_column(
					$this->item_helpers->remote_data_load_config( 'listing_field_rows_strict' ),
					'BD_FIELD_ID'
				),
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
			'BD_LISTING_ID'    => array(
				'name' => esc_html_x( 'Listing ID', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'int',
			),
			'BD_LISTING_TITLE' => array(
				'name' => esc_html_x( 'Listing title', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'text',
			),
			'BD_LISTING_URL'   => array(
				'name' => esc_html_x( 'Listing URL', 'Business Directory Plugin', 'uncanny-automator' ),
				'type' => 'url',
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
	 * @return bool|null
	 * @throws Action_Error_Exception When an input is invalid, the listing is missing, or the save doesn't leave the listing as asked.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! function_exists( 'wpbdp_save_listing' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Business Directory Plugin is not active.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$listing_input = trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );
		$listing_id    = $this->item_helpers->to_positive_id( $listing_input );
		$post          = $listing_id ? get_post( $listing_id ) : null;

		if ( ! $post instanceof WP_Post || Business_Directory_Plugin_Helpers::POST_TYPE !== $post->post_type ) {
			/* translators: %s: The listing value */
			throw Action_Error_Exception::not_found( sprintf( esc_html_x( 'Listing "%s" was not found.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $listing_input ) ) );
		}

		$categories = $this->item_helpers->selected_category_ids( $parsed, 'BD_CATEGORY' );

		if ( '' !== $categories['error'] ) {
			throw Action_Error_Exception::not_found( esc_html( $categories['error'] ) );
		}

		$requested_status = $this->keep( $parsed['BD_POST_STATUS'] ?? '', '' );

		if ( '' !== $requested_status && $requested_status !== $post->post_status && ! $this->item_helpers->is_listing_post_status( $requested_status ) ) {
			/* translators: %s: The status value */
			throw Action_Error_Exception::validation_failed( sprintf( esc_html_x( 'The status "%s" is not Published, Pending review or Draft.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $requested_status ) ) );
		}

		// A renewal earlier in this request may have left the cached plan row
		// stale; passing its old expiry back would undo the renewal.
		$this->item_helpers->clear_listing_cache();

		$listing = $this->item_helpers->get_listing( $listing_id );

		$this->apply_expiry_check( $listing );

		// The check may have drafted the listing, and a `wpbdp_listing_expired`
		// listener may have renewed it, so the save gets the values it left.
		$this->item_helpers->clear_listing_cache();
		clean_post_cache( $listing_id );

		$plan           = is_object( $listing ) ? $listing->get_fee_plan() : false;
		$listing_status = is_object( $listing ) ? (string) $listing->get_status( false, false ) : '';
		$post_status    = '' === $requested_status ? (string) get_post_status( $listing_id ) : $requested_status;

		$unresolved = array();
		$fields     = $this->item_helpers->drop_empty_values(
			$this->item_helpers->parse_field_rows( $parsed['BD_LISTING_FIELDS'] ?? '', $unresolved )
		);

		$category_ids = empty( $categories['ids'] ) ? $this->item_helpers->listing_category_ids( $listing_id ) : $categories['ids'];
		$expiration   = is_object( $plan ) && ! empty( $plan->expiration_date ) ? $plan->expiration_date : '';

		// wpbdp_save_listing() overwrites every key below; see the class docblock.
		$listing_args = array(
			'listing_id'      => $listing_id,
			'post_title'      => wp_slash( $this->keep( $parsed['BD_LISTING_TITLE'] ?? '', $post->post_title ) ),
			'post_content'    => wp_slash( $this->keep( $parsed['BD_LISTING_CONTENT'] ?? '', $post->post_content ) ),
			'post_excerpt'    => wp_slash( $this->keep( $parsed['BD_LISTING_EXCERPT'] ?? '', $post->post_excerpt ) ),
			'post_author'     => absint( $post->post_author ),
			'post_status'     => $post_status,
			'post_name'       => $post->post_name,
			'categories'      => $category_ids,
			'fields'          => $fields,
			'expiration_date' => $expiration,
			'append_images'   => true,
		);

		$keep_post_fields = $this->post_fields_keeper( $post, $post_status );

		add_filter( 'wp_insert_post_data', $keep_post_fields, 1, 2 );

		try {
			$result = wpbdp_save_listing( $listing_args, true );
		} finally {
			remove_filter( 'wp_insert_post_data', $keep_post_fields, 1 );
		}

		if ( is_wp_error( $result ) ) {
			throw Action_Error_Exception::execution_failed( esc_html( $result->get_error_message() ) );
		}

		if ( 0 === $this->item_helpers->listing_id_from( $result ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The listing could not be updated.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$tags       = $this->item_helpers->to_string_list( $parsed['BD_LISTING_TAGS'] ?? '' );
		$tags_error = empty( $tags ) ? '' : $this->item_helpers->set_listing_tags( $listing_id, $tags );

		if ( '' !== $tags_error ) {
			/* translators: 1: Listing ID, 2: What went wrong with its tags */
			throw Action_Error_Exception::execution_failed( esc_html( sprintf( esc_html_x( 'Listing %1$d was saved, but %2$s.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, $tags_error ) ) );
		}

		$error = $this->check_end_state( $listing_id, absint( $post->post_author ), $post_status, $category_ids, $expiration, $listing_status );

		if ( '' !== $error ) {
			throw Action_Error_Exception::execution_failed( esc_html( $error ) );
		}

		$this->hydrate_tokens(
			array(
				'BD_LISTING_ID'    => $listing_id,
				'BD_LISTING_TITLE' => $this->item_helpers->plain_text( get_post_field( 'post_title', $listing_id ) ),
				'BD_LISTING_URL'   => (string) get_permalink( $listing_id ),
			)
		);

		// The listing was saved, so unknown field rows complete with a notice.
		if ( ! empty( $unresolved ) ) {
			$this->set_complete_with_notice( true );
			/* translators: %s: Comma-separated list of custom field names */
			$this->add_error( new Action_Error( Error_Code::NOT_FOUND, sprintf( esc_html_x( 'These custom fields no longer exist and were skipped: %s', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( implode( ', ', $unresolved ) ) ) ) );
			return null;
		}

		return true;
	}

	/**
	 * Read the listing back (R12): the save must leave the owner, the post
	 * status, the categories, the expiry and the listing status as the action
	 * meant them. Returns the error, or '' when the listing is right.
	 *
	 * @param int    $listing_id
	 * @param int    $author_id
	 * @param string $post_status
	 * @param int[]  $category_ids
	 * @param string $expiration
	 * @param string $listing_status The status the expiry check left.
	 *
	 * @return string
	 */
	private function check_end_state( $listing_id, $author_id, $post_status, $category_ids, $expiration, $listing_status ) {

		clean_post_cache( $listing_id );
		$this->item_helpers->clear_listing_cache();

		$saved_categories = $this->item_helpers->listing_category_ids( $listing_id );
		$listing          = $this->item_helpers->get_listing( $listing_id );
		$plan             = is_object( $listing ) ? $listing->get_fee_plan() : false;
		$saved_expiration = is_object( $plan ) && ! empty( $plan->expiration_date ) ? (string) $plan->expiration_date : '';
		$saved_status     = is_object( $listing ) ? (string) $listing->get_status( false, false ) : '';

		// The expiry passed between the check and the save: update_plan() wrote
		// `expired` without the plugin's expiry steps.
		if ( 'expired' === $saved_status && 'expired' !== $listing_status ) {
			/* translators: %d: Listing ID */
			return sprintf( esc_html_x( 'Listing %d was marked expired by Business Directory without its expiry steps: the listing was not unpublished and no expiry notifications were sent.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id );
		}

		sort( $category_ids );
		sort( $saved_categories );

		$problems = array();

		if ( $saved_status !== $listing_status ) {
			$problems[] = esc_html_x( 'its listing status changed', 'Business Directory Plugin', 'uncanny-automator' );
		}

		if ( absint( get_post_field( 'post_author', $listing_id ) ) !== $author_id ) {
			$problems[] = esc_html_x( 'its owner changed', 'Business Directory Plugin', 'uncanny-automator' );
		}

		if ( get_post_status( $listing_id ) !== $post_status ) {
			$problems[] = esc_html_x( 'its status is not the one set', 'Business Directory Plugin', 'uncanny-automator' );
		}

		if ( array_map( 'absint', $category_ids ) !== $saved_categories ) {
			$problems[] = esc_html_x( 'its categories are not the ones set', 'Business Directory Plugin', 'uncanny-automator' );
		}

		if ( '' !== $expiration && $saved_expiration !== $expiration ) {
			$problems[] = esc_html_x( 'its expiration date changed', 'Business Directory Plugin', 'uncanny-automator' );
		}

		if ( empty( $problems ) ) {
			return '';
		}

		/* translators: 1: Listing ID, 2: Comma-separated list of problems */
		return sprintf( esc_html_x( 'Listing %1$d was saved, but %2$s.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, implode( ', ', $problems ) );
	}

	/**
	 * The status check of the wp-admin listing save: an expired listing whose
	 * expiry is empty or ahead is recalculated, and any other listing whose
	 * expiry has passed is expired with the plugin's own steps. No plan row
	 * means nothing, as wp-admin returns early.
	 *
	 * @param \WPBDP_Listing|null $listing
	 *
	 * @return void
	 */
	private function apply_expiry_check( $listing ) {

		$plan = is_object( $listing ) ? $listing->get_fee_plan() : false;

		if ( ! is_object( $plan ) ) {
			return;
		}

		$expiration  = ! empty( $plan->expiration_date ) ? (string) $plan->expiration_date : '';
		$not_expired = '' !== $expiration && strtotime( $expiration ) > current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Business Directory compares its site-time expiry this way.

		if ( 'expired' === $listing->get_status() ) {
			if ( '' === $expiration || $not_expired ) {
				$listing->get_status( true, true );
			}
			return;
		}

		if ( '' !== $expiration && ! $not_expired ) {
			$listing->set_status( 'expired' );
		}
	}

	/**
	 * The `wp_insert_post_data` filter for the save's first write of this
	 * listing, which restores the fields the plugin doesn't pass. The dates are
	 * restored with the status WordPress gives them (a date ahead is
	 * scheduled), except where wp_update_post() would date the write: a draft
	 * or pending listing with no date set. A scheduled listing the action
	 * publishes is published now. Later writes, such as a listener's, are
	 * left alone.
	 *
	 * @param WP_Post $post        The listing before the save.
	 * @param string  $post_status The status the save writes.
	 *
	 * @return \Closure
	 */
	private function post_fields_keeper( WP_Post $post, $post_status ) {

		$kept = false;

		return static function ( $data, $postarr ) use ( $post, $post_status, &$kept ) {

			if ( $kept || (int) ( $postarr['ID'] ?? 0 ) !== $post->ID ) {
				return $data;
			}

			$kept = true;

			// $data is slashed, and WordPress unslashes it after this filter.
			foreach ( array( 'post_password', 'comment_status', 'ping_status', 'post_parent', 'menu_order', 'to_ping', 'pinged', 'post_content_filtered' ) as $field ) {
				$data[ $field ] = wp_slash( $post->$field );
			}

			$undated   = in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) && '0000-00-00 00:00:00' === $post->post_date_gmt;
			$published = 'future' === $post->post_status && 'publish' === $post_status;

			if ( $undated || $published ) {
				return $data;
			}

			$data['post_date']     = $post->post_date;
			$data['post_date_gmt'] = $post->post_date_gmt;

			if ( in_array( $data['post_status'], array( 'publish', 'future' ), true ) ) {
				$data['post_status'] = strtotime( $post->post_date_gmt ) - strtotime( gmdate( 'Y-m-d H:i:s' ) ) >= MINUTE_IN_SECONDS ? 'future' : 'publish';
			}

			return $data;
		};
	}

	/**
	 * Return the supplied value, or the current one when nothing was supplied.
	 *
	 * @param mixed  $supplied
	 * @param string $current
	 *
	 * @return string
	 */
	private function keep( $supplied, $current ) {

		$supplied = is_scalar( $supplied ) ? trim( (string) $supplied ) : '';

		return '' === $supplied ? (string) $current : $supplied;
	}
}
