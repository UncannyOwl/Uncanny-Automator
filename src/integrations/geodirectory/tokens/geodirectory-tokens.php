<?php

namespace Uncanny_Automator\Integrations\Geodirectory;

use WP_Comment;
use WP_Post;

/**
 * Class Geodirectory_Tokens
 *
 * The token groups the GeoDirectory triggers share, as define/hydrate pairs
 * (R23): the listing (the shared set, plus the location and custom-field
 * tokens of the selected listing type) and the review (T3 and T8).
 *
 * @package Uncanny_Automator\Integrations\Geodirectory
 */
class Geodirectory_Tokens {

	/**
	 * The location columns a listing type keeps when location is on.
	 */
	const LOCATION_COLUMNS = array( 'street', 'street2', 'city', 'region', 'country', 'zip', 'latitude', 'longitude' );

	/**
	 * Custom-field types whose column holds no value a recipe can use as is.
	 */
	const SKIPPED_FIELD_TYPES = array( 'address', 'categories', 'tags', 'images', 'file', 'fieldset', 'business_hours' );

	/**
	 * Fields the shared set already covers, or that have no detail column.
	 */
	const SKIPPED_FIELDS = array( 'post_title', 'post_content', 'post_category', 'post_tags', 'post_images', 'featured' );

	/**
	 * @var Geodirectory_Helpers
	 */
	private $helpers;

	/**
	 * @param Geodirectory_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/* -------------------------------------------------------------------------
	 * Listing tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * The listing tokens: the shared set always, the location and custom-field
	 * tokens only for a selected listing type.
	 *
	 * @param string $post_type The selected listing type; '' or '-1' for any.
	 *
	 * @return array
	 */
	public function listing_definitions( $post_type ) {

		$definitions = array(
			$this->token_def( 'GD_LISTING_ID', esc_html_x( 'Listing ID', 'GeoDirectory', 'uncanny-automator' ), 'int' ),
			$this->token_def( 'GD_LISTING_TITLE', esc_html_x( 'Listing title', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_URL', esc_html_x( 'Listing URL', 'GeoDirectory', 'uncanny-automator' ), 'url' ),
			$this->token_def( 'GD_LISTING_TYPE', esc_html_x( 'Listing type', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_STATUS', esc_html_x( 'Listing status', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_AUTHOR_ID', esc_html_x( 'Listing author ID', 'GeoDirectory', 'uncanny-automator' ), 'int' ),
			$this->token_def( 'GD_LISTING_CATEGORIES', esc_html_x( 'Listing categories', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_TAGS', esc_html_x( 'Listing tags', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_FEATURED', esc_html_x( 'Featured', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_LISTING_RATING', esc_html_x( 'Overall rating', 'GeoDirectory', 'uncanny-automator' ), 'float' ),
			$this->token_def( 'GD_LISTING_RATING_COUNT', esc_html_x( 'Review count', 'GeoDirectory', 'uncanny-automator' ), 'int' ),
		);

		foreach ( $this->type_columns( $post_type ) as $column => $label ) {
			$definitions[] = $this->token_def( $this->field_token_id( $column ), $label, 'text' );
		}

		return $definitions;
	}

	/**
	 * The listing token values, the full keyset of listing_definitions().
	 *
	 * @param int    $post_id
	 * @param string $post_type The selected listing type; '' or '-1' for any.
	 *
	 * @return array
	 */
	public function listing_values( $post_id, $post_type ) {

		$post_id = absint( $post_id );
		$post    = get_post( $post_id );
		$values  = $this->empty_keyset( $this->listing_definitions( $post_type ) );

		if ( ! $post instanceof WP_Post || ! $this->helpers->is_gd_post_type( $post->post_type ) ) {
			return $values;
		}

		$values = array_merge(
			$values,
			array(
				'GD_LISTING_ID'           => $post_id,
				'GD_LISTING_TITLE'        => (string) $post->post_title,
				'GD_LISTING_URL'          => (string) get_permalink( $post_id ),
				'GD_LISTING_TYPE'         => (string) $post->post_type,
				'GD_LISTING_STATUS'       => (string) $post->post_status,
				'GD_LISTING_AUTHOR_ID'    => absint( $post->post_author ),
				'GD_LISTING_CATEGORIES'   => $this->term_names( $post_id, $this->helpers->category_taxonomy( $post->post_type ) ),
				'GD_LISTING_TAGS'         => $this->term_names( $post_id, $post->post_type . '_tags' ),
				'GD_LISTING_FEATURED'     => $this->helpers->get_field( $post_id, 'featured', '0' ),
				'GD_LISTING_RATING'       => (float) $this->helpers->get_field( $post_id, 'overall_rating', '0' ),
				'GD_LISTING_RATING_COUNT' => absint( $this->helpers->get_field( $post_id, 'rating_count', '0' ) ),
			)
		);

		foreach ( array_keys( $this->type_columns( $post_type ) ) as $column ) {
			$values[ $this->field_token_id( $column ) ] = $this->helpers->get_field( $post_id, $column );
		}

		return $values;
	}

	/**
	 * A selected type's location and custom-field columns, as column => label.
	 *
	 * @param string $post_type
	 *
	 * @return array<string,string>
	 */
	private function type_columns( $post_type ) {

		$post_type = (string) $post_type;

		if ( '-1' === $post_type || ! $this->helpers->is_gd_post_type( $post_type ) ) {
			return array();
		}

		$columns = array();

		foreach ( $this->helpers->custom_fields( $post_type ) as $field ) {

			$key  = (string) ( $field['htmlvar_name'] ?? '' );
			$type = (string) ( $field['field_type'] ?? '' );

			if ( 'address' === $type ) {
				foreach ( self::LOCATION_COLUMNS as $column ) {
					if ( $this->helpers->column_exists( $post_type, $column ) ) {
						$columns[ $column ] = $this->location_label( $column );
					}
				}
				continue;
			}

			if ( '' === $key || in_array( $type, self::SKIPPED_FIELD_TYPES, true ) || in_array( $key, self::SKIPPED_FIELDS, true ) || ! $this->helpers->column_exists( $post_type, $key ) ) {
				continue;
			}

			$columns[ $key ] = $this->helpers->field_label( $field );
		}

		return $columns;
	}

	/**
	 * @param string $column
	 *
	 * @return string
	 */
	public function location_label( $column ) {

		$labels = array(
			'street'    => esc_html_x( 'Street', 'GeoDirectory', 'uncanny-automator' ),
			'street2'   => esc_html_x( 'Street 2', 'GeoDirectory', 'uncanny-automator' ),
			'city'      => esc_html_x( 'City', 'GeoDirectory', 'uncanny-automator' ),
			'region'    => esc_html_x( 'Region', 'GeoDirectory', 'uncanny-automator' ),
			'country'   => esc_html_x( 'Country', 'GeoDirectory', 'uncanny-automator' ),
			'zip'       => esc_html_x( 'Zip', 'GeoDirectory', 'uncanny-automator' ),
			'latitude'  => esc_html_x( 'Latitude', 'GeoDirectory', 'uncanny-automator' ),
			'longitude' => esc_html_x( 'Longitude', 'GeoDirectory', 'uncanny-automator' ),
		);

		return $labels[ $column ] ?? (string) $column;
	}

	/**
	 * @param string $column
	 *
	 * @return string
	 */
	public function field_token_id( $column ) {
		return 'GD_FIELD_' . sanitize_key( (string) $column );
	}

	/**
	 * @param int    $post_id
	 * @param string $taxonomy
	 *
	 * @return string
	 */
	private function term_names( $post_id, $taxonomy ) {

		if ( '' === (string) $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}

		$terms = get_the_terms( absint( $post_id ), $taxonomy );

		return is_array( $terms ) ? implode( ', ', wp_list_pluck( $terms, 'name' ) ) : '';
	}

	/* -------------------------------------------------------------------------
	 * Review tokens: one pair for T3 and T8.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return array
	 */
	public function review_definitions() {
		return array(
			$this->token_def( 'GD_REVIEW_ID', esc_html_x( 'Review ID', 'GeoDirectory', 'uncanny-automator' ), 'int' ),
			$this->token_def( 'GD_REVIEW_RATING', esc_html_x( 'Rating', 'GeoDirectory', 'uncanny-automator' ), 'float' ),
			$this->token_def( 'GD_REVIEW_CONTENT', esc_html_x( 'Review text', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_REVIEW_AUTHOR', esc_html_x( 'Reviewer name', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
			$this->token_def( 'GD_REVIEW_AUTHOR_EMAIL', esc_html_x( 'Reviewer email', 'GeoDirectory', 'uncanny-automator' ), 'email' ),
			$this->token_def( 'GD_REVIEW_APPROVED', esc_html_x( 'Review approved', 'GeoDirectory', 'uncanny-automator' ), 'text' ),
		);
	}

	/**
	 * @param int   $comment_id
	 * @param mixed $rating The dispatcher's rating.
	 *
	 * @return array
	 */
	public function review_values( $comment_id, $rating ) {

		$comment = get_comment( absint( $comment_id ) );

		if ( ! $comment instanceof WP_Comment ) {
			return $this->empty_keyset( $this->review_definitions() );
		}

		return array(
			'GD_REVIEW_ID'           => absint( $comment->comment_ID ),
			'GD_REVIEW_RATING'       => (float) $rating,
			'GD_REVIEW_CONTENT'      => (string) $comment->comment_content,
			'GD_REVIEW_AUTHOR'       => (string) $comment->comment_author,
			'GD_REVIEW_AUTHOR_EMAIL' => (string) $comment->comment_author_email,
			'GD_REVIEW_APPROVED'     => (string) $comment->comment_approved,
		);
	}

	/* -------------------------------------------------------------------------
	 * Shapes.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array
	 */
	public function token_def( $id, $name, $type ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}

	/**
	 * @param array $definitions
	 *
	 * @return array
	 */
	public function empty_keyset( $definitions ) {

		$keyset = array();

		foreach ( (array) $definitions as $definition ) {
			if ( isset( $definition['tokenId'] ) ) {
				$keyset[ $definition['tokenId'] ] = '';
			}
		}

		return $keyset;
	}
}
