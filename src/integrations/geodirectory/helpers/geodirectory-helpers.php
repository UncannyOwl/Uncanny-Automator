<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_User;

/**
 * Class Geodirectory_Helpers
 *
 * The trigger pickers, listing reads, binding checks and token access of the
 * Free GeoDirectory triggers. Pro's actions and conditions build on it through
 * Geodirectory_Pro_Helpers.
 *
 * Listing types are dynamic (every GeoDirectory post type starts with `gd_`),
 * and custom-field values are columns of the type's detail table.
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 */
class Geodirectory_Helpers extends Abstract_Helpers {

	/**
	 * Upper bound on rows pulled into a picker.
	 */
	const OPTIONS_LIMIT = 100;

	/**
	 * @var array<string,bool>
	 */
	private $column_cache = array();

	/**
	 * @var Geodirectory_Tokens|null
	 */
	private $tokens = null;

	/* -------------------------------------------------------------------------
	 * remote_data segments.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listing_types( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->listing_type_options( true ) );
	}

	/**
	 * Listings of the chosen type, searched by title; "Any listing" first.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listings( $request ): array {
		return $this->remote_data_success(
			$this->listing_options( $request->get_field_value( 'GD_POST_TYPE' ), true, $request->get_search_query() )
		);
	}

	/* -------------------------------------------------------------------------
	 * Pickers.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function listing_type_options( $include_any ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'value' => '-1',
				'text'  => esc_html_x( 'Any listing type', 'GeoDirectory', 'uncanny-automator' ),
			);
		}

		if ( ! function_exists( 'geodir_get_posttypes' ) ) {
			return $options;
		}

		foreach ( (array) geodir_get_posttypes( 'options' ) as $slug => $label ) {
			if ( '' !== (string) $slug ) {
				$options[] = array(
					'value' => (string) $slug,
					'text'  => '' !== (string) $label ? (string) $label : (string) $slug,
				);
			}
		}

		return $options;
	}

	/**
	 * Listings of one type, matching a title search. "Any listing type" offers
	 * only "Any listing" (R14).
	 *
	 * @param string $post_type
	 * @param bool   $include_any
	 * @param string $search
	 *
	 * @return array
	 */
	public function listing_options( $post_type, $include_any, $search = '' ) {

		$post_type = (string) $post_type;
		$search    = trim( (string) $search );
		$options   = array();

		if ( $include_any && '' === $search ) {
			$options[] = array(
				'value' => '-1',
				'text'  => esc_html_x( 'Any listing', 'GeoDirectory', 'uncanny-automator' ),
			);
		}

		if ( '-1' === $post_type || ! $this->is_gd_post_type( $post_type ) ) {
			return $options;
		}

		$posts = get_posts(
			array(
				'post_type'        => $post_type,
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'numberposts'      => self::OPTIONS_LIMIT,
				's'                => $search,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		foreach ( $posts as $post ) {
			$options[] = array(
				'value' => (string) $post->ID,
				'text'  => '' !== $post->post_title ? $post->post_title : sprintf( '#%d', $post->ID ),
			);
		}

		return $options;
	}

	/**
	 * The trigger listing pair: Listing type, then a listing search, both with
	 * "Any". Neither carries tokens of its own; define_tokens() reads the type.
	 *
	 * @return array
	 */
	public function trigger_listing_fields() {
		return array(
			array(
				'option_code'     => 'GD_POST_TYPE',
				'label'           => esc_html_x( 'Listing type', 'GeoDirectory', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->remote_data_load_config( 'listing_types' ),
			),
			array(
				'option_code'     => 'GD_LISTING',
				'label'           => esc_html_x( 'Listing', 'GeoDirectory', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'options'         => array(),
				'relevant_tokens' => array(),
				'remote_data'     => $this->remote_data_search_config( 'listings', array( 'GD_POST_TYPE' ) ),
				'description'     => esc_html_x( 'Type to search the listings of the selected type.', 'GeoDirectory', 'uncanny-automator' ),
			),
		);
	}

	/* -------------------------------------------------------------------------
	 * Listings.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param string $post_type
	 *
	 * @return bool
	 */
	public function is_gd_post_type( $post_type ) {
		return '' !== (string) $post_type && function_exists( 'geodir_is_gd_post_type' ) && (bool) geodir_is_gd_post_type( (string) $post_type );
	}

	/**
	 * @param int $post_id
	 *
	 * @return bool
	 */
	public function is_listing( $post_id ) {
		return absint( $post_id ) > 0 && $this->is_gd_post_type( (string) get_post_type( absint( $post_id ) ) );
	}

	/**
	 * Does a trigger's saved Listing type and Listing match this listing? "Any"
	 * is `-1`; an empty saved value matches nothing (R15).
	 *
	 * @param array $trigger
	 * @param int   $post_id
	 *
	 * @return bool
	 */
	public function matches_selection( $trigger, $post_id ) {

		$post_id   = absint( $post_id );
		$post_type = (string) get_post_type( $post_id );
		$type      = (string) ( $trigger['meta']['GD_POST_TYPE'] ?? '' );
		$listing   = (string) ( $trigger['meta']['GD_LISTING'] ?? '' );

		if ( 0 === $post_id || ! $this->is_gd_post_type( $post_type ) || '' === $type || '' === $listing ) {
			return false;
		}

		if ( '-1' !== $type && $type !== $post_type ) {
			return false;
		}

		return '-1' === $listing || ( ctype_digit( $listing ) && (int) $listing === $post_id );
	}

	/**
	 * One detail column through GeoDirectory; '' (or the fallback) when empty.
	 *
	 * @param int    $post_id
	 * @param string $key
	 * @param string $fallback
	 *
	 * @return string
	 */
	public function get_field( $post_id, $key, $fallback = '' ) {

		$post_id = absint( $post_id );

		if ( 0 === $post_id || '' === (string) $key || ! function_exists( 'geodir_get_post_meta' ) ) {
			return $fallback;
		}

		$value = geodir_get_post_meta( $post_id, (string) $key, true );

		if ( false === $value || null === $value || ! is_scalar( $value ) ) {
			return $fallback;
		}

		return (string) $value;
	}

	/**
	 * Is a column part of a listing type's detail table?
	 *
	 * @param string $post_type
	 * @param string $column
	 *
	 * @return bool
	 */
	public function column_exists( $post_type, $column ) {

		$post_type = (string) $post_type;
		$column    = (string) $column;
		$key       = $post_type . ':' . $column;

		if ( ! isset( $this->column_cache[ $key ] ) ) {
			$this->column_cache[ $key ] = '' !== $column
				&& $this->is_gd_post_type( $post_type )
				&& function_exists( 'geodir_db_cpt_table' )
				&& function_exists( 'geodir_column_exist' )
				&& (bool) geodir_column_exist( geodir_db_cpt_table( $post_type ), $column );
		}

		return $this->column_cache[ $key ];
	}

	/**
	 * A listing type's active custom fields, as GeoDirectory lists them.
	 *
	 * @param string $post_type
	 *
	 * @return array[]
	 */
	public function custom_fields( $post_type ) {

		if ( ! $this->is_gd_post_type( $post_type ) || ! function_exists( 'geodir_post_custom_fields' ) ) {
			return array();
		}

		return array_values( array_filter( (array) geodir_post_custom_fields( '', 'all', (string) $post_type ), 'is_array' ) );
	}

	/**
	 * @param array $field A custom-field row.
	 *
	 * @return string
	 */
	public function field_label( $field ) {

		foreach ( array( 'admin_title', 'frontend_title', 'clabels', 'htmlvar_name' ) as $key ) {
			if ( ! empty( $field[ $key ] ) ) {
				return (string) $field[ $key ];
			}
		}

		return '';
	}

	/**
	 * The type's category taxonomy.
	 *
	 * @param string $post_type
	 *
	 * @return string
	 */
	public function category_taxonomy( $post_type ) {

		if ( ! $this->is_gd_post_type( $post_type ) || ! function_exists( 'geodir_get_taxonomies' ) ) {
			return '';
		}

		$taxonomies = geodir_get_taxonomies( (string) $post_type );

		return is_array( $taxonomies ) && ! empty( $taxonomies ) ? (string) reset( $taxonomies ) : '';
	}

	/* -------------------------------------------------------------------------
	 * Binding (R1).
	 * ---------------------------------------------------------------------- */

	/**
	 * A stored user a run may bind: one that exists and that
	 * automator_can_bind_user() allows (never an administrator other than the
	 * logged-in user). 0 otherwise.
	 *
	 * @param mixed $user_id
	 *
	 * @return int
	 */
	public function bindable_user( $user_id ) {

		if ( ! is_numeric( $user_id ) || 0 >= (int) $user_id ) {
			return 0;
		}

		$user = get_userdata( (int) $user_id );

		return $user instanceof WP_User && automator_can_bind_user( $user ) ? (int) $user->ID : 0;
	}

	/**
	 * A listing's author, unless the listing came from a logged-out
	 * submission: author 0, or an author GeoDirectory matched from a typed
	 * email (`_gd_logged_out_post_author`).
	 *
	 * @param int $post_id
	 *
	 * @return int
	 */
	public function listing_author( $post_id ) {

		$post_id = absint( $post_id );

		if ( '' !== (string) get_post_meta( $post_id, '_gd_logged_out_post_author', true ) ) {
			return 0;
		}

		return absint( get_post_field( 'post_author', $post_id ) );
	}

	/* -------------------------------------------------------------------------
	 * Tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param string $post_type The selected listing type.
	 *
	 * @return array
	 */
	public function listing_token_definitions( $post_type ) {
		return $this->tokens()->listing_definitions( $post_type );
	}

	/**
	 * @param int    $post_id
	 * @param string $post_type The selected listing type.
	 *
	 * @return array
	 */
	public function listing_token_values( $post_id, $post_type ) {
		return $this->tokens()->listing_values( $post_id, $post_type );
	}

	/**
	 * @return array
	 */
	public function review_token_definitions() {
		return $this->tokens()->review_definitions();
	}

	/**
	 * @param int   $comment_id
	 * @param mixed $rating
	 *
	 * @return array
	 */
	public function review_token_values( $comment_id, $rating ) {
		return $this->tokens()->review_values( $comment_id, $rating );
	}

	/**
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array
	 */
	public function token_def( $id, $name, $type ) {
		return $this->tokens()->token_def( $id, $name, $type );
	}

	/**
	 * @param array $definitions
	 *
	 * @return array
	 */
	public function empty_keyset( $definitions ) {
		return $this->tokens()->empty_keyset( $definitions );
	}

	/**
	 * @param string $column
	 *
	 * @return string
	 */
	public function location_label( $column ) {
		return $this->tokens()->location_label( $column );
	}

	/**
	 * @return Geodirectory_Tokens
	 */
	private function tokens() {

		if ( null === $this->tokens ) {
			$this->tokens = new Geodirectory_Tokens( $this );
		}

		return $this->tokens;
	}
}
