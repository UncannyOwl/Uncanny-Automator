<?php

namespace Uncanny_Automator\Integrations\Metform;

use MetForm\Core\Entries\Action;
use Throwable;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WP_Post;

/**
 * Class Metform_Helpers
 *
 * MetForm keeps forms and entries as `metform-form` and `metform-entry` posts
 * with the rest in post meta; a form's fields come from MetForm's own field map.
 *
 * @package Uncanny_Automator\Integrations\Metform
 */
class Metform_Helpers extends Abstract_Helpers {

	/**
	 * The "Any form" value.
	 */
	const ANY = '-1';

	/**
	 * @var Metform_Tokens|null
	 */
	private $tokens = null;

	/**
	 * Field maps read in this request, by form id.
	 *
	 * @var array<int,array>
	 */
	private $field_cache = array();

	/* -------------------------------------------------------------------------
	 * Availability.
	 * ---------------------------------------------------------------------- */

	/**
	 * Is MetForm loaded? Its main class exists on every version; 4.2.0 defines no
	 * version constant.
	 *
	 * @return bool
	 */
	public function plugin_ready() {
		return class_exists( '\MetForm\Plugin' );
	}

	/**
	 * Is Elementor loaded, at the 3.0.1 MetForm below 4.3.3 needs before it
	 * registers anything?
	 *
	 * @return bool
	 */
	public function elementor_ready() {
		return $this->supported_elementor( $this->elementor_version() );
	}

	/**
	 * Does the loaded MetForm need Elementor? From 4.3.3 MetForm has its own form
	 * builder and runs without Elementor. 4.2.0 defines no version constant.
	 *
	 * @return bool
	 */
	public function needs_elementor() {

		$version = $this->metform_version();

		return '' === $version || version_compare( $version, '4.3.3', '<' );
	}

	/**
	 * MetForm, and below 4.3.3 also Elementor 3.0.1 or later.
	 *
	 * @return bool
	 */
	public function ready() {
		return $this->plugin_ready() && ( ! $this->needs_elementor() || $this->elementor_ready() );
	}

	/* -------------------------------------------------------------------------
	 * Remote data.
	 * ---------------------------------------------------------------------- */

	/**
	 * Forms, "Any form" first.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_forms( $request ): array {
		return $this->remote_data_success( $this->form_options( true ) );
	}

	/* -------------------------------------------------------------------------
	 * Forms.
	 * ---------------------------------------------------------------------- */

	/**
	 * The Form select the triggers share. Field tokens follow the selected form,
	 * so it sets no relevant tokens of its own.
	 *
	 * @return array
	 */
	public function form_field() {
		return array(
			'option_code'           => 'METFORM_FORM',
			'label'                 => esc_html_x( 'Form', 'MetForm', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => true,
			'options'               => array(),
			'supports_custom_value' => false,
			'relevant_tokens'       => array(),
			'remote_data'           => $this->remote_data_load_config( 'forms' ),
		);
	}

	/**
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function form_options( $include_any = false ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'value' => self::ANY,
				'text'  => esc_html_x( 'Any form', 'MetForm', 'uncanny-automator' ),
			);
		}

		foreach ( $this->forms() as $form ) {
			$options[] = array(
				'value' => (string) $form->ID,
				'text'  => $this->form_name( $form ),
			);
		}

		return $options;
	}

	/**
	 * Every published form.
	 *
	 * @return WP_Post[]
	 */
	public function forms() {

		if ( ! $this->plugin_ready() ) {
			return array();
		}

		return (array) get_posts(
			array(
				'post_type'        => 'metform-form',
				'post_status'      => 'publish',
				'numberposts'      => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);
	}

	/**
	 * A form's name, or `#id` when it has none; '' when it is not a form.
	 *
	 * @param WP_Post|int|null $form
	 *
	 * @return string
	 */
	public function form_name( $form ) {

		if ( ! $form instanceof WP_Post ) {
			$form = get_post( absint( $form ) );
		}

		if ( ! $form instanceof WP_Post || 'metform-form' !== $form->post_type ) {
			return '';
		}

		$title = trim( (string) $form->post_title );

		return '' !== $title ? $title : sprintf( '#%d', absint( $form->ID ) );
	}

	/**
	 * Does the submitted form match the saved Form selection? "Any form" is the
	 * string '-1', compared before any cast; an empty selection matches nothing.
	 *
	 * @param mixed $selected
	 * @param mixed $form_id The hook's form id.
	 *
	 * @return bool
	 */
	public function matches_form( $selected, $form_id ) {

		$selected = is_scalar( $selected ) ? trim( (string) $selected ) : '';
		$form_id  = $this->positive_int( $form_id );

		if ( 0 === $form_id || '' === $selected ) {
			return false;
		}

		if ( self::ANY === $selected ) {
			return true;
		}

		return $this->positive_int( $selected ) === $form_id;
	}

	/* -------------------------------------------------------------------------
	 * Fields.
	 * ---------------------------------------------------------------------- */

	/**
	 * A form's input fields as `input name => array( 'label', 'type' )`, from
	 * MetForm's own field map. Empty when the form has none or the map can't be
	 * read.
	 *
	 * @param int $form_id
	 *
	 * @return array<string,array>
	 */
	public function form_fields( $form_id ) {

		$form_id = absint( $form_id );

		if ( 0 === $form_id || ! $this->ready() ) {
			return array();
		}

		if ( ! isset( $this->field_cache[ $form_id ] ) ) {
			$this->field_cache[ $form_id ] = $this->parse_fields( $this->raw_fields( $form_id ) );
		}

		return $this->field_cache[ $form_id ];
	}

	/* -------------------------------------------------------------------------
	 * Tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param mixed $selected The saved Form selection.
	 *
	 * @return array
	 */
	public function submission_token_definitions( $selected ) {
		return $this->tokens()->definitions( $selected );
	}

	/**
	 * @param mixed $selected  The saved Form selection.
	 * @param array $hook_args
	 *
	 * @return array
	 */
	public function submission_token_values( $selected, $hook_args ) {
		return $this->tokens()->values( $selected, $hook_args );
	}

	/**
	 * A token's parse pieces, pointed at the field's converted id when the
	 * recipe's field token predates the form's conversion to MetForm's builder.
	 *
	 * @param mixed $pieces      Recipe id, token identifier, token id.
	 * @param mixed $replace_arg The run the token is parsed for.
	 *
	 * @return mixed
	 */
	public function saved_token_pieces( $pieces, $replace_arg ) {

		if ( ! is_array( $pieces ) || ! isset( $pieces[1], $pieces[2] ) ) {
			return $pieces;
		}

		$saved = Automator()->db->token->get( $pieces[1], $replace_arg );
		$saved = is_array( $saved ) ? $saved : json_decode( (string) $saved, true );

		$pieces[2] = $this->tokens()->saved_field_token_id( $pieces[2], is_array( $saved ) ? $saved : array() );

		return $pieces;
	}

	/* -------------------------------------------------------------------------
	 * Entries.
	 * ---------------------------------------------------------------------- */

	/**
	 * Has the account an entry, not in the trash, that MetForm recorded for it?
	 * A guest submission records no account. "Any form" is '-1'.
	 *
	 * @param int        $user_id
	 * @param int|string $form_id
	 *
	 * @return bool
	 */
	public function has_submitted( $user_id, $form_id ) {

		$user_id = absint( $user_id );
		$any     = self::ANY === ( is_scalar( $form_id ) ? trim( (string) $form_id ) : '' );
		$form_id = $any ? 0 : $this->positive_int( is_string( $form_id ) ? trim( $form_id ) : $form_id );

		if ( 0 === $user_id || ( ! $any && 0 === $form_id ) || ! $this->plugin_ready() ) {
			return false;
		}

		$meta_query = array(
			array(
				'key'   => 'metform_entries__user_id',
				'value' => $user_id,
			),
		);

		if ( ! $any ) {
			$meta_query[] = array(
				'key'   => 'metform_entries__form_id',
				'value' => $form_id,
			);
		}

		$entries = get_posts(
			array(
				'post_type'        => 'metform-entry',
				'post_status'      => 'any',
				'numberposts'      => 1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- one row answers yes or no; the ruleset's -1 limit flags any positive value.
				'fields'           => 'ids',
				'suppress_filters' => false,
				'meta_query'       => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- MetForm records the account only in entry meta.
			)
		);

		return ! empty( $entries );
	}

	/* -------------------------------------------------------------------------
	 * Internals.
	 * ---------------------------------------------------------------------- */

	/**
	 * @return Metform_Tokens
	 */
	private function tokens() {

		if ( null === $this->tokens ) {
			$this->tokens = new Metform_Tokens( $this );
		}

		return $this->tokens;
	}

	/**
	 * @param mixed $version
	 *
	 * @return bool
	 */
	private function supported_elementor( $version ) {
		return is_string( $version ) && '' !== $version && version_compare( $version, '3.0.1', '>=' );
	}

	/**
	 * The loaded MetForm's version, '' when it defines none.
	 *
	 * @return string
	 */
	protected function metform_version() {
		return defined( 'METFORM_VERSION' ) ? (string) METFORM_VERSION : '';
	}

	/**
	 * The loaded Elementor's version, '' when Elementor is not loaded.
	 *
	 * @return string
	 */
	protected function elementor_version() {
		return defined( 'ELEMENTOR_VERSION' ) ? (string) ELEMENTOR_VERSION : '';
	}

	/**
	 * MetForm's field map for a form. A form whose layout can't be read must not
	 * take the recipe builder down with it.
	 *
	 * @param int $form_id
	 *
	 * @return array
	 */
	private function raw_fields( $form_id ) {

		if ( ! class_exists( '\MetForm\Core\Entries\Action' ) ) {
			return array();
		}

		try {
			$fields = Action::instance()->get_fields( $form_id );
		} catch ( Throwable $e ) {
			return array();
		}

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * @param array $raw Input name => the widget's settings object.
	 *
	 * @return array<string,array>
	 */
	private function parse_fields( $raw ) {

		$fields = array();

		foreach ( $raw as $key => $settings ) {

			$key = (string) $key;

			if ( '' === $key || ! is_object( $settings ) ) {
				continue;
			}

			$label = trim( (string) ( $settings->mf_input_label ?? '' ) );
			$type  = (string) ( $settings->widgetType ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Elementor's property name.

			$fields[ $key ] = array(
				'label' => '' !== $label ? $label : $key,
				'type'  => str_replace( '[]', '', trim( $type ) ),
			);
		}

		return $fields;
	}

	/**
	 * @param mixed $value
	 *
	 * @return int A positive integer, or 0.
	 */
	private function positive_int( $value ) {

		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		return is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0;
	}
}
