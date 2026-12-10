<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

/**
 * Trait Business_Directory_Plugin_Options
 *
 * The remote-data segments and option builders of the Business Directory
 * Plugin helper.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 */
trait Business_Directory_Plugin_Options {

	/* -------------------------------------------------------------------------
	 * Remote data.
	 * ---------------------------------------------------------------------- */

	/**
	 * Categories for triggers, "Any category" first.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_categories( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->category_options( true ) );
	}

	/**
	 * Categories for actions, conditions and loop filters.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_categories_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->category_options( false ) );
	}

	/**
	 * Listings for triggers, "Any listing" first; searchable.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listings( $request ): array {
		return $this->remote_data_success( $this->listing_options( $this->search_query( $request ), true ) );
	}

	/**
	 * Listings for actions and conditions; searchable.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listings_strict( $request ): array {
		return $this->remote_data_success( $this->listing_options( $this->search_query( $request ), false ) );
	}

	/**
	 * Fee plans for triggers, "Any fee plan" first.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_fee_plans( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->fee_plan_options( true ) );
	}

	/**
	 * Fee plans for actions. The empty first option leaves the plan to the
	 * plugin, which assigns its free plan; a select always has a value, so
	 * "leave empty" needs an option of its own.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_fee_plans_strict( $request ): array {
		unset( $request );

		// "The free plan" stands for it, so it isn't listed a second time.
		$free    = function_exists( 'wpbdp_get_fee_plan' ) ? wpbdp_get_fee_plan( 'free' ) : null;
		$free_id = is_object( $free ) && isset( $free->id ) ? (string) $free->id : '';
		$plans   = array();

		foreach ( $this->fee_plan_options( false ) as $option ) {
			if ( $free_id !== $option['value'] ) {
				$plans[] = $option;
			}
		}

		return $this->remote_data_success(
			array_merge(
				array(
					array(
						'text'  => esc_html_x( 'The free plan', 'Business Directory Plugin', 'uncanny-automator' ),
						'value' => '',
					),
				),
				$plans
			)
		);
	}

	/**
	 * Internal listing statuses for triggers, "Any status" first.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listing_statuses( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->listing_status_options( true ) );
	}

	/**
	 * Internal listing statuses for actions and conditions.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listing_statuses_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->listing_status_options( false ) );
	}

	/**
	 * Payment statuses for triggers, "Any status" first.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_payment_statuses( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->payment_status_options( true ) );
	}

	/**
	 * Users for the actions' Author field, searched by name, email or login.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_users_strict( $request ): array {

		$search = $this->search_query( $request );
		$args   = array(
			'number'  => 50,
			'orderby' => 'display_name',
			'fields'  => array( 'ID', 'display_name', 'user_email' ),
		);

		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$options = array();

		foreach ( get_users( $args ) as $user ) {
			$options[] = array(
				'text'  => $this->plain_text( sprintf( '%1$s (%2$s)', $user->display_name, $user->user_email ) ),
				'value' => (string) $user->ID,
			);
		}

		return $this->remote_data_success( $options );
	}

	/**
	 * One repeater row per custom form field the actions can write. The
	 * hidden BD_FIELD_ID column is what a saved row is matched by; the label
	 * is only shown.
	 *
	 * Title, description and short description have their own action fields,
	 * and categories and tags their own selectors, so those associations are
	 * left out.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return array
	 */
	protected function remote_data_get_listing_field_rows_strict( $request ): array {

		unset( $request );

		$rows = array();

		foreach ( $this->get_form_fields() as $field ) {
			if ( in_array( $field->get_association(), Business_Directory_Plugin_Tokens::CORE_ASSOCIATIONS, true ) ) {
				continue;
			}
			$rows[] = array(
				'BD_FIELD_ID'    => (string) absint( $field->get_id() ),
				'BD_FIELD'       => $this->field_label( $field ),
				'BD_FIELD_VALUE' => '',
			);
		}

		return $this->remote_data_success( $rows, 'rows' );
	}

	/* -------------------------------------------------------------------------
	 * Option builders.
	 * ---------------------------------------------------------------------- */

	/**
	 * Category options, indented to show the term hierarchy.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function category_options( $include_any ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any category', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => self::ANY,
			);
		}

		$terms = get_terms(
			array(
				'taxonomy'   => self::TAX_CATEGORY,
				'hide_empty' => false,
				'number'     => self::OPTIONS_LIMIT,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $terms ) ) {
			return $options;
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		return array_merge( $options, $this->flatten_terms( $by_parent, 0, 0 ) );
	}

	/**
	 * Depth-first flatten of the grouped term tree into indented options.
	 *
	 * @param array $by_parent Terms grouped by parent term id.
	 * @param int   $parent_id Parent term id to emit children for.
	 * @param int   $depth     Current nesting depth.
	 *
	 * @return array
	 */
	private function flatten_terms( $by_parent, $parent_id, $depth ) {

		if ( ! isset( $by_parent[ $parent_id ] ) || $depth > 10 ) {
			return array();
		}

		$options = array();

		foreach ( $by_parent[ $parent_id ] as $term ) {
			$options[] = array(
				'text'  => $this->plain_text( str_repeat( '— ', $depth ) . $term->name ),
				'value' => (string) $term->term_id,
			);
			$options   = array_merge( $options, $this->flatten_terms( $by_parent, (int) $term->term_id, $depth + 1 ) );
		}

		return $options;
	}

	/**
	 * Listing options.
	 *
	 * @param string $search
	 * @param bool   $include_any
	 *
	 * @return array
	 */
	public function listing_options( $search = '', $include_any = false ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any listing', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => self::ANY,
			);
		}

		$args = array(
			'post_type'      => self::POST_TYPE,
			'post_status'    => array( 'publish', 'pending', 'draft', 'private', 'future' ),
			'posts_per_page' => self::OPTIONS_LIMIT,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'no_found_rows'  => true,
		);

		if ( '' !== (string) $search ) {
			$args['s'] = (string) $search;
		}

		foreach ( get_posts( $args ) as $listing ) {
			$options[] = array(
				'text'  => $this->plain_text( $listing->post_title ),
				'value' => (string) $listing->ID,
			);
		}

		return $options;
	}

	/**
	 * Fee plan options: every plan, including free, disabled and private ones,
	 * which the plugin's defaults hide.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function fee_plan_options( $include_any ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any fee plan', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => self::ANY,
			);
		}

		if ( ! function_exists( 'wpbdp_get_fee_plans' ) ) {
			return $options;
		}

		$plans = wpbdp_get_fee_plans(
			array(
				'enabled'         => 'all',
				'include_free'    => true,
				'include_private' => true,
				'admin_view'      => true,
			)
		);

		foreach ( (array) $plans as $plan ) {
			if ( ! is_object( $plan ) || ! isset( $plan->id ) ) {
				continue;
			}
			$options[] = array(
				'text'  => $this->plain_text( isset( $plan->label ) ? $plan->label : '#' . $plan->id ),
				'value' => (string) $plan->id,
			);
		}

		return $options;
	}

	/**
	 * Internal listing status options.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function listing_status_options( $include_any ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any status', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => self::ANY,
			);
		}

		foreach ( $this->get_listing_stati() as $value => $label ) {
			$options[] = array(
				'text'  => $this->plain_text( $label ),
				'value' => (string) $value,
			);
		}

		return $options;
	}

	/**
	 * Payment status options.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function payment_status_options( $include_any ) {

		$options = array();

		if ( true === $include_any ) {
			$options[] = array(
				'text'  => esc_html_x( 'Any status', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => self::ANY,
			);
		}

		foreach ( $this->get_payment_stati() as $value => $label ) {
			$options[] = array(
				'text'  => $this->plain_text( $label ),
				'value' => (string) $value,
			);
		}

		return $options;
	}

	/**
	 * Text for a picker option or a token: plain, with no markup. The builder
	 * escapes on display, so HTML-escaped text shows "&#039;" in a picker, and
	 * WordPress stores "&" as "&amp;" in term and user names and in titles saved
	 * without the unfiltered_html capability. Tags are stripped after decoding,
	 * so an escaped "&lt;script&gt;" a visitor typed never becomes a tag.
	 *
	 * @param string $text
	 *
	 * @return string
	 */
	public function plain_text( $text ) {
		return wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * The search term of a remote-data request.
	 *
	 * @param Remote_Data_Request $request
	 *
	 * @return string
	 */
	private function search_query( $request ) {

		if ( ! is_object( $request ) || ! method_exists( $request, 'get_search_query' ) ) {
			return '';
		}

		return (string) $request->get_search_query();
	}
}
