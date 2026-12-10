<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App\Recipe_Runner\Services\Error_Code;
use Uncanny_Automator\App\Recipe_Runner\Value_Objects\Action_Error;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Business_Directory_Create_Listing
 *
 * Creates a listing with wpbdp_save_listing(), which fires the plugin's
 * `wpbdp_add_listing`, then assigns the fee plan again with set_fee_plan():
 * the save leaves the listing without an expiration date, so a timed plan
 * would never expire. The plan is assigned before anything else can fail
 * the run, and the tags are written last.
 *
 * The save passes the title, description and short description to
 * wp_insert_post(), which unslashes them, so they are slashed first.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 * @since 8.2.0
 *
 * @property Business_Directory_Plugin_Helpers $item_helpers
 */
class Business_Directory_Create_Listing extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'BUSINESS_DIRECTORY' );
		$this->set_action_code( 'BUSINESS_DIRECTORY_CREATE_LISTING' );
		$this->set_action_meta( 'BD_LISTING_TITLE' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The listing title */
				esc_html_x( 'Create {{a listing:%1$s}}', 'Business Directory Plugin', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a listing}}', 'Business Directory Plugin', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'Title', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'  => 'text',
				'required'    => true,
			),
			array(
				'option_code' => 'BD_LISTING_CONTENT',
				'label'       => esc_html_x( 'Description', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'  => 'textarea',
				'required'    => false,
			),
			array(
				'option_code' => 'BD_LISTING_EXCERPT',
				'label'       => esc_html_x( 'Short description', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'  => 'textarea',
				'required'    => false,
			),
			array(
				'option_code'           => 'BD_LISTING_AUTHOR',
				'label'                 => esc_html_x( 'Author', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => false,
				'options'               => array(),
				'relevant_tokens'       => array(),
				'supports_custom_value' => true,
				'description'           => esc_html_x( 'Leave empty to use the user the recipe runs for. A recipe with no user uses the "Owner of anonymous listings" setting.', 'Business Directory Plugin', 'uncanny-automator' ),
				'remote_data'           => $this->item_helpers->remote_data_search_config( 'users_strict' ),
			),
			array(
				'option_code'              => 'BD_CATEGORY',
				'label'                    => esc_html_x( 'Categories', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'               => 'select',
				'required'                 => true,
				'supports_multiple_values' => true,
				'options'                  => array(),
				'relevant_tokens'          => array(),
				'remote_data'              => $this->item_helpers->remote_data_load_config( 'categories_strict' ),
			),
			array(
				'option_code'     => 'BD_LISTING_TAGS',
				'label'           => esc_html_x( 'Tags', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'A comma-separated list of tags.', 'Business Directory Plugin', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'BD_FEE_PLAN',
				'label'           => esc_html_x( 'Fee plan', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => false,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->item_helpers->remote_data_load_config( 'fee_plans_strict' ),
			),
			array(
				'option_code'           => 'BD_POST_STATUS',
				'label'                 => esc_html_x( 'Post status', 'Business Directory Plugin', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => false,
				'relevant_tokens'       => array(),
				'supports_custom_value' => false,
				'options'               => $this->item_helpers->post_status_options(),
			),
			$this->custom_fields_repeater(),
		);
	}

	/**
	 * The directory's custom form fields, one repeater row per field.
	 *
	 * @return array
	 */
	private function custom_fields_repeater() {
		return array(
			'option_code'       => 'BD_LISTING_FIELDS',
			'input_type'        => 'repeater',
			'label'             => esc_html_x( 'Custom fields', 'Business Directory Plugin', 'uncanny-automator' ),
			'description'       => esc_html_x( 'Values for the directory form fields. Leave a value empty to skip that field.', 'Business Directory Plugin', 'uncanny-automator' ),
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
	 * @throws Action_Error_Exception When an input is invalid, a named entity is missing, or the listing isn't saved as asked.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! function_exists( 'wpbdp_save_listing' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'Business Directory Plugin is not active.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$title = trim( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );

		if ( '' === $title ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A listing title is required.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$categories = $this->item_helpers->selected_category_ids( $parsed, 'BD_CATEGORY' );

		if ( '' !== $categories['error'] ) {
			throw Action_Error_Exception::not_found( esc_html( $categories['error'] ) );
		}

		if ( empty( $categories['ids'] ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'At least one category is required.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$post_status = trim( (string) ( $parsed['BD_POST_STATUS'] ?? '' ) );

		if ( '' !== $post_status && ! $this->item_helpers->is_listing_post_status( $post_status ) ) {
			/* translators: %s: The post status value */
			throw Action_Error_Exception::validation_failed( sprintf( esc_html_x( 'The post status "%s" is not Published, Pending review or Draft.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $post_status ) ) );
		}

		$author_id = $this->resolve_author( trim( (string) ( $parsed['BD_LISTING_AUTHOR'] ?? '' ) ), absint( $user_id ) );
		$plan      = $this->resolve_plan( trim( (string) ( $parsed['BD_FEE_PLAN'] ?? '' ) ) );

		$unresolved = array();
		$fields     = $this->item_helpers->parse_field_rows( $parsed['BD_LISTING_FIELDS'] ?? '', $unresolved );

		$listing_args = array(
			'post_title'   => wp_slash( $title ),
			'post_content' => wp_slash( (string) ( $parsed['BD_LISTING_CONTENT'] ?? '' ) ),
			'post_excerpt' => wp_slash( (string) ( $parsed['BD_LISTING_EXCERPT'] ?? '' ) ),
			'post_author'  => $author_id,
			'categories'   => $categories['ids'],
			'fields'       => $this->item_helpers->drop_empty_values( $fields ),
		);

		if ( '' !== $post_status ) {
			$listing_args['post_status'] = $post_status;
		}

		if ( is_object( $plan ) ) {
			$listing_args['plan_id'] = absint( $plan->id );
		}

		$listing = wpbdp_save_listing( $listing_args, true );

		if ( is_wp_error( $listing ) ) {
			throw Action_Error_Exception::execution_failed( esc_html( $listing->get_error_message() ) );
		}

		$listing_id = $this->item_helpers->listing_id_from( $listing );

		if ( 0 === $listing_id ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The listing could not be created.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		$error = $this->check_end_state( $listing, $listing_id, $author_id, $categories['ids'], $plan );

		if ( '' !== $error ) {
			throw Action_Error_Exception::execution_failed( esc_html( $error ) );
		}

		$tags       = $this->item_helpers->to_string_list( $parsed['BD_LISTING_TAGS'] ?? '' );
		$tags_error = empty( $tags ) ? '' : $this->item_helpers->set_listing_tags( $listing_id, $tags );

		if ( '' !== $tags_error ) {
			/* translators: 1: Listing ID, 2: What went wrong with its tags */
			throw Action_Error_Exception::execution_failed( esc_html( sprintf( esc_html_x( 'Listing %1$d was created, but %2$s.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, $tags_error ) ) );
		}

		$this->hydrate_tokens(
			array(
				'BD_LISTING_ID'    => $listing_id,
				'BD_LISTING_TITLE' => $this->item_helpers->plain_text( get_post_field( 'post_title', $listing_id ) ),
				'BD_LISTING_URL'   => (string) get_permalink( $listing_id ),
			)
		);

		// The listing is complete, so custom fields that no longer exist only
		// add a notice.
		if ( ! empty( $unresolved ) ) {
			$this->set_complete_with_notice( true );
			/* translators: %s: Comma-separated list of custom field names */
			$this->add_error( new Action_Error( Error_Code::NOT_FOUND, sprintf( esc_html_x( 'These custom fields no longer exist and were skipped: %s', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( implode( ', ', $unresolved ) ) ) ) );
			return null;
		}

		return true;
	}

	/**
	 * The listing's owner: the Author field, else the recipe's user, else the
	 * plugin's anonymous-listing owner.
	 *
	 * @param string $author_input
	 * @param int    $recipe_user_id
	 *
	 * @return int
	 * @throws Action_Error_Exception When the owner is not an existing user.
	 */
	private function resolve_author( $author_input, $recipe_user_id ) {

		if ( '' !== $author_input ) {
			$author_id = $this->item_helpers->resolve_user_id( $author_input );

			if ( 0 === $author_id ) {
				/* translators: %s: The Author value entered on the action */
				throw Action_Error_Exception::not_found( sprintf( esc_html_x( 'The author "%s" could not be matched to a WordPress user.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $author_input ) ) );
			}

			return $author_id;
		}

		if ( 0 !== $recipe_user_id ) {
			return $recipe_user_id;
		}

		$author_id = $this->item_helpers->fallback_owner_id();

		if ( 0 === $author_id || false === get_userdata( $author_id ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The listing has no owner: the Author field is empty, the recipe has no user, and the "Owner of anonymous listings" setting does not match a user.', 'Business Directory Plugin', 'uncanny-automator' ) );
		}

		return $author_id;
	}

	/**
	 * The fee plan to assign: the selected plan, or the free plan when none is
	 * selected (null when the site has none).
	 *
	 * @param string $plan_input
	 *
	 * @return object|null
	 * @throws Action_Error_Exception When a selected plan does not exist.
	 */
	private function resolve_plan( $plan_input ) {

		if ( '' === $plan_input ) {
			$plan = wpbdp_get_fee_plan( 'free' );
			return is_object( $plan ) ? $plan : null;
		}

		$plan = ctype_digit( $plan_input ) ? wpbdp_get_fee_plan( absint( $plan_input ) ) : false;

		if ( ! is_object( $plan ) ) {
			/* translators: %s: The fee plan value entered on the action */
			throw Action_Error_Exception::not_found( sprintf( esc_html_x( 'The fee plan "%s" does not exist.', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( $plan_input ) ) );
		}

		return $plan;
	}

	/**
	 * Assign the plan again, which calculates the expiration date from now, then
	 * read the listing back (R12): its owner, its categories, its plan, and an
	 * expiry when the plan has a duration. The plan comes first, so a listing
	 * that fails a later check still expires. Returns the error, or '' when
	 * the listing is right.
	 *
	 * @param \WPBDP_Listing $listing
	 * @param int            $listing_id
	 * @param int            $author_id
	 * @param int[]          $category_ids The selected categories.
	 * @param object|null    $plan
	 *
	 * @return string
	 */
	private function check_end_state( $listing, $listing_id, $author_id, $category_ids, $plan ) {

		if ( is_object( $plan ) ) {
			$listing->set_fee_plan( $plan );
			$this->item_helpers->clear_listing_cache();
		}

		if ( absint( get_post_field( 'post_author', $listing_id ) ) !== $author_id ) {
			/* translators: 1: Listing ID, 2: User ID */
			return sprintf( esc_html_x( 'Listing %1$d was created, but it is not owned by user %2$d.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, $author_id );
		}

		$selected_categories = array_map( 'absint', $category_ids );
		$saved_categories    = $this->item_helpers->listing_category_ids( $listing_id );

		sort( $selected_categories );
		sort( $saved_categories );

		if ( $selected_categories !== $saved_categories ) {
			/* translators: %d: Listing ID */
			return sprintf( esc_html_x( 'Listing %d was created, but its categories are not the ones set.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id );
		}

		if ( ! is_object( $plan ) ) {
			return '';
		}

		$row = $listing->get_fee_plan();

		if ( ! is_object( $row ) || absint( $row->fee_id ) !== absint( $plan->id ) ) {
			/* translators: 1: Listing ID, 2: The fee plan name */
			return sprintf( esc_html_x( 'Listing %1$d was created, but the fee plan "%2$s" could not be assigned.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, $plan->label );
		}

		if ( 0 < absint( $plan->days ?? 0 ) && empty( $row->expiration_date ) ) {
			/* translators: 1: Listing ID, 2: The fee plan name */
			return sprintf( esc_html_x( 'Listing %1$d was created with the fee plan "%2$s", but it has no expiration date.', 'Business Directory Plugin', 'uncanny-automator' ), $listing_id, $plan->label );
		}

		return '';
	}
}
