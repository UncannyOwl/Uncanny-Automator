<?php

namespace Uncanny_Automator\Integrations\Business_Directory_Plugin;

use Exception;
use Uncanny_Automator\Recipe\Abstract_Helpers;
use WPBDP_Listing;
use WPBDP_Payment;
use WPBDP_Utils;

/**
 * Class Business_Directory_Plugin_Helpers
 *
 * Plugin readers, the run-user binding rules and the token groups for the
 * Business Directory Plugin integration. The remote-data segments and option
 * builders are in Business_Directory_Plugin_Options.
 *
 * @package Uncanny_Automator\Integrations\Business_Directory_Plugin
 */
class Business_Directory_Plugin_Helpers extends Abstract_Helpers {

	use Business_Directory_Plugin_Options;

	/**
	 * "Any" sentinel used by trigger dropdowns. Actions, conditions and loop
	 * filters use the `_strict` segments, which never include it.
	 */
	const ANY = '-1';

	/**
	 * Listing post type. WPBDP_POST_TYPE is only defined once the plugin has
	 * booted, so the literal keeps the helper usable before that.
	 */
	const POST_TYPE = 'wpbdp_listing';

	/**
	 * Category taxonomy (WPBDP_CATEGORY_TAX).
	 */
	const TAX_CATEGORY = 'wpbdp_category';

	/**
	 * Tag taxonomy (WPBDP_TAGS_TAX).
	 */
	const TAX_TAG = 'wpbdp_tag';

	/**
	 * Upper bound on eagerly loaded dropdown rows.
	 */
	const OPTIONS_LIMIT = 500;

	/**
	 * Internal listing statuses that are never a meaningful choice: `unknown`
	 * is recalculated away on the next read, and `legacy` only exists on
	 * pre-5.0 rows.
	 *
	 * @var string[]
	 */
	const HIDDEN_LISTING_STATI = array( 'unknown', 'legacy' );

	/**
	 * The shared token groups, built on first use.
	 *
	 * @var Business_Directory_Plugin_Tokens|null
	 */
	private $tokens = null;

	/* -------------------------------------------------------------------------
	 * Plugin readers.
	 * ---------------------------------------------------------------------- */

	/**
	 * The WordPress post statuses the actions can save a listing with.
	 *
	 * @return array
	 */
	public function post_status_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Pending review', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => 'pending',
			),
			array(
				'text'  => esc_html_x( 'Published', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => 'publish',
			),
			array(
				'text'  => esc_html_x( 'Draft', 'Business Directory Plugin', 'uncanny-automator' ),
				'value' => 'draft',
			),
		);
	}

	/**
	 * Whether a value is one of the post statuses the actions can save.
	 *
	 * @param string $status
	 *
	 * @return bool
	 */
	public function is_listing_post_status( $status ) {
		return in_array( (string) $status, array_column( $this->post_status_options(), 'value' ), true );
	}

	/**
	 * Selectable internal listing statuses, keyed value => label.
	 *
	 * @return array<string, string>
	 */
	public function get_listing_stati() {

		if ( ! class_exists( 'WPBDP_Listing' ) ) {
			return array();
		}

		$stati = (array) WPBDP_Listing::get_stati();

		foreach ( self::HIDDEN_LISTING_STATI as $hidden ) {
			unset( $stati[ $hidden ] );
		}

		return $stati;
	}

	/**
	 * Payment statuses, keyed value => label.
	 *
	 * @return array<string, string>
	 */
	public function get_payment_stati() {

		if ( ! class_exists( 'WPBDP_Payment' ) ) {
			return array();
		}

		return (array) WPBDP_Payment::get_stati();
	}

	/**
	 * Label for an internal listing status.
	 *
	 * @param string $status
	 *
	 * @return string
	 */
	public function listing_status_label( $status ) {
		$stati  = class_exists( 'WPBDP_Listing' ) ? (array) WPBDP_Listing::get_stati() : array();
		$status = (string) $status;
		return isset( $stati[ $status ] ) ? (string) $stati[ $status ] : $status;
	}

	/**
	 * Label for a payment status.
	 *
	 * @param string $status
	 *
	 * @return string
	 */
	public function payment_status_label( $status ) {
		$stati  = $this->get_payment_stati();
		$status = (string) $status;
		return isset( $stati[ $status ] ) ? (string) $stati[ $status ] : $status;
	}

	/**
	 * A listing model, or null for anything that is not a listing post. The
	 * ID must be a whole number: "-1" or text never reads as a listing.
	 *
	 * @param int|string $listing_id
	 *
	 * @return \WPBDP_Listing|null
	 */
	public function get_listing( $listing_id ) {

		$listing_id = $this->to_positive_id( $listing_id );

		if ( 0 === $listing_id || ! function_exists( 'wpbdp_get_listing' ) ) {
			return null;
		}

		$listing = wpbdp_get_listing( $listing_id );

		return is_object( $listing ) ? $listing : null;
	}

	/**
	 * The listing id out of a hook argument: some hooks pass the id, others
	 * the WPBDP_Listing model, whose `$id` property is private.
	 *
	 * @param mixed $listing
	 *
	 * @return int
	 */
	public function listing_id_from( $listing ) {

		if ( is_object( $listing ) ) {
			return method_exists( $listing, 'get_id' ) ? absint( $listing->get_id() ) : 0;
		}

		return is_scalar( $listing ) ? absint( $listing ) : 0;
	}

	/**
	 * Clear the plugin's cached plan rows, so plan, expiry and status reads
	 * see what is stored.
	 *
	 * @return void
	 */
	public function clear_listing_cache() {
		WPBDP_Utils::cache_delete_group( 'wpbdp_listings' );
	}

	/**
	 * Category term ids attached to a listing.
	 *
	 * @param int $listing_id
	 *
	 * @return int[]
	 */
	public function listing_category_ids( $listing_id ) {

		$listing = $this->get_listing( $listing_id );

		if ( null === $listing ) {
			return array();
		}

		$terms = $listing->get_categories( 'ids' );

		return is_wp_error( $terms ) ? array() : array_map( 'absint', (array) $terms );
	}

	/**
	 * Whether the listing is in the selected category or one of its child
	 * categories. "Any" matches every listing; a missing selection matches
	 * none.
	 *
	 * @param int         $listing_id
	 * @param string|null $selected
	 *
	 * @return bool
	 */
	public function listing_matches_category( $listing_id, $selected ) {

		if ( null === $selected ) {
			return false;
		}

		if ( self::ANY === (string) $selected ) {
			return true;
		}

		$term_id = absint( $selected );

		if ( 0 === $term_id ) {
			return false;
		}

		$children = get_term_children( $term_id, self::TAX_CATEGORY );
		$accepted = array_merge( array( $term_id ), is_wp_error( $children ) ? array() : array_map( 'absint', $children ) );

		return array() !== array_intersect( $accepted, $this->listing_category_ids( $listing_id ) );
	}

	/* -------------------------------------------------------------------------
	 * Who a run belongs to.
	 * ---------------------------------------------------------------------- */

	/**
	 * The plugin's anonymous-listing owner, resolved as its private
	 * default_author() and get_default_admin_user() do: the "Owner of anonymous
	 * listings" setting as a user id or a login; when the setting is empty, the
	 * user whose email is `new_admin_email`, else the first administrator,
	 * else 1. A login that matches no user resolves to 0.
	 *
	 * @return int
	 */
	public function fallback_owner_id() {

		$owner = wpbdp_get_option( 'default-listing-author' );

		if ( empty( $owner ) ) {
			return $this->default_admin_user_id();
		}

		if ( is_numeric( $owner ) ) {
			return absint( $owner );
		}

		$user = get_user_by( 'login', (string) $owner );

		return $user ? (int) $user->ID : 0;
	}

	/**
	 * The listing's owner when a recipe may run as them: an existing user, not
	 * the anonymous-listing owner, and one automator_can_bind_user() allows,
	 * which refuses an administrator who is not the logged-in user. 0
	 * otherwise.
	 *
	 * @param int $listing_id
	 *
	 * @return int
	 */
	public function bindable_owner_id( $listing_id ) {

		$owner_id = $this->listing_owner_id( $listing_id );

		if ( 0 === $owner_id || false === get_userdata( $owner_id ) ) {
			return 0;
		}

		if ( $owner_id === $this->fallback_owner_id() ) {
			return 0;
		}

		return automator_can_bind_user( $owner_id ) ? $owner_id : 0;
	}

	/**
	 * The run's user for the "A user …" triggers: with someone logged in, that
	 * user, and only when they own the listing; with nobody logged in, the
	 * owner bindable_owner_id() allows. 0 means the trigger does not fire.
	 *
	 * @param int $listing_id
	 *
	 * @return int
	 */
	public function user_trigger_owner_id( $listing_id ) {

		$session_user = get_current_user_id();

		if ( 0 !== $session_user ) {
			return $session_user === $this->listing_owner_id( $listing_id ) ? $session_user : 0;
		}

		return $this->bindable_owner_id( $listing_id );
	}

	/**
	 * The listing's post_author.
	 *
	 * @param int $listing_id
	 *
	 * @return int
	 */
	private function listing_owner_id( $listing_id ) {

		$listing_id = absint( $listing_id );

		return 0 === $listing_id ? 0 : absint( get_post_field( 'post_author', $listing_id ) );
	}

	/**
	 * The plugin's default admin user: the `new_admin_email` user, else the
	 * first administrator, else 1.
	 *
	 * @return int
	 */
	private function default_admin_user_id() {

		$admin = get_user_by( 'email', (string) get_option( 'new_admin_email' ) );

		if ( $admin ) {
			return (int) $admin->ID;
		}

		$admins = get_users(
			array(
				'fields' => array( 'ID' ),
				'role'   => 'administrator',
				'number' => 1,
			)
		);

		return empty( $admins ) ? 1 : (int) $admins[0]->ID;
	}

	/* -------------------------------------------------------------------------
	 * Form fields and field values.
	 * ---------------------------------------------------------------------- */

	/**
	 * Every form field defined for the directory.
	 *
	 * @return \WPBDP_Form_Field[]
	 */
	public function get_form_fields() {

		$wpbdp = function_exists( 'wpbdp' ) ? wpbdp() : null;

		if ( ! is_object( $wpbdp ) || ! isset( $wpbdp->form_fields ) || ! is_object( $wpbdp->form_fields ) ) {
			return array();
		}

		$fields = $wpbdp->form_fields->get_fields();

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * A form field's label, or `#id` when it has none.
	 *
	 * @param \WPBDP_Form_Field $field
	 *
	 * @return string
	 */
	public function field_label( $field ) {

		if ( ! is_object( $field ) || ! method_exists( $field, 'get_id' ) ) {
			return '';
		}

		$label = method_exists( $field, 'get_label' ) ? (string) $field->get_label() : '';

		return '' !== $label ? $label : '#' . $field->get_id();
	}

	/**
	 * The form field with this id, or null when it no longer exists. Saved
	 * repeater rows are matched by id only: a label can be renamed and then
	 * reused by another field.
	 *
	 * @param int|string $field_id
	 *
	 * @return \WPBDP_Form_Field|null
	 */
	public function form_field_by_id( $field_id ) {

		$field_id = $this->to_positive_id( $field_id );

		if ( 0 === $field_id || ! function_exists( 'wpbdp_get_form_field' ) ) {
			return null;
		}

		$field = wpbdp_get_form_field( $field_id );

		return is_object( $field ) && absint( $field->get_id() ) === $field_id ? $field : null;
	}

	/**
	 * A user id from an id, an email address or a login; 0 when none matches.
	 *
	 * @param string $identifier
	 *
	 * @return int
	 */
	public function resolve_user_id( $identifier ) {

		$identifier = trim( (string) $identifier );

		if ( '' === $identifier ) {
			return 0;
		}

		if ( ctype_digit( $identifier ) ) {
			$user = get_userdata( absint( $identifier ) );
			return $user ? absint( $user->ID ) : 0;
		}

		$user = is_email( $identifier ) ? get_user_by( 'email', $identifier ) : get_user_by( 'login', $identifier );

		return $user ? absint( $user->ID ) : 0;
	}

	/**
	 * A whole-number ID from a field or token value, or 0. A negative number,
	 * "-1" included, a decimal or text is not an ID, so it is never cast into
	 * one (R15).
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function to_positive_id( $value ) {

		if ( is_int( $value ) ) {
			return max( 0, $value );
		}

		$value = is_string( $value ) ? trim( $value ) : '';

		return '' !== $value && ctype_digit( $value ) ? (int) $value : 0;
	}

	/**
	 * The ID of an existing directory category, or 0.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function category_id( $value ) {

		$term_id = $this->to_positive_id( $value );

		return 0 !== $term_id && term_exists( $term_id, self::TAX_CATEGORY ) ? $term_id : 0;
	}

	/**
	 * The categories a multi-select holds, checked before anything is written:
	 * a value that isn't the ID of an existing category is an error, never
	 * dropped (R15). With "Use a token/custom value" the builder saves the
	 * automator_custom_value sentinel and puts the value in {code}_custom,
	 * which the action parser unwraps only for a single value.
	 *
	 * @param array  $parsed
	 * @param string $option_code
	 *
	 * @return array{ids: int[], error: string}
	 */
	public function selected_category_ids( $parsed, $option_code ) {

		$items  = $this->to_string_list( $parsed[ $option_code ] ?? '' );
		$custom = in_array( 'automator_custom_value', $items, true );

		if ( $custom ) {
			$items = array_merge(
				array_diff( $items, array( 'automator_custom_value' ) ),
				$this->to_string_list( $parsed[ $option_code . '_custom' ] ?? '' )
			);
		}

		$ids = array();

		foreach ( $items as $item ) {

			$term_id = $this->category_id( $item );

			if ( 0 === $term_id ) {
				return array(
					'ids'   => array(),
					/* translators: %s: The category value */
					'error' => sprintf( esc_html_x( 'The category "%s" does not exist.', 'Business Directory Plugin', 'uncanny-automator' ), $item ),
				);
			}

			$ids[] = $term_id;
		}

		if ( $custom && empty( $ids ) ) {
			return array(
				'ids'   => array(),
				'error' => esc_html_x( 'The category token or custom value gave no category.', 'Business Directory Plugin', 'uncanny-automator' ),
			);
		}

		return array(
			'ids'   => array_values( array_unique( $ids ) ),
			'error' => '',
		);
	}

	/**
	 * A comma-separated or JSON-encoded value as a list of trimmed, non-empty
	 * strings.
	 *
	 * @param mixed $value
	 *
	 * @return string[]
	 */
	public function to_string_list( $value ) {

		if ( is_array( $value ) ) {
			$items = $value;
		} else {
			// A re-saved custom-only multi-select arrives as the JSON string
			// "automator_custom_value".
			$decoded = json_decode( (string) $value, true );
			$items   = is_array( $decoded ) ? $decoded : explode( ',', is_string( $decoded ) ? $decoded : (string) $value );
		}

		$items = array_map( 'trim', array_map( 'strval', array_filter( $items, 'is_scalar' ) ) );

		return array_values( array_filter( $items, 'strlen' ) );
	}

	/**
	 * A custom-field repeater's rows as a field_id => value map for
	 * wpbdp_save_listing(). Each row is matched by the field id it saved, never
	 * by its label. A row with a value whose field no longer exists, or that
	 * saved no id, is reported through $unresolved, so the action can log it.
	 *
	 * Recipe values are strings, as CSV cells are, so each non-empty value goes
	 * through the field type's CSV conversion, as the plugin's CSV import does.
	 * Without it a URL field, which stores array( url, text ), drops a bare
	 * string. Empty values stay '' so drop_empty_values() still skips them.
	 *
	 * @param mixed    $rows       Repeater value (JSON string or array).
	 * @param string[] $unresolved Filled with the names that could not be resolved.
	 *
	 * @return array<int, mixed>
	 */
	public function parse_field_rows( $rows, &$unresolved = array() ) {

		$unresolved = array();

		if ( ! is_array( $rows ) ) {
			$rows = json_decode( (string) $rows, true );
		}

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$values = array();

		foreach ( $rows as $row ) {

			if ( ! is_array( $row ) ) {
				continue;
			}

			$field_id = isset( $row['BD_FIELD_ID'] ) && is_scalar( $row['BD_FIELD_ID'] ) ? trim( (string) $row['BD_FIELD_ID'] ) : '';
			$value    = isset( $row['BD_FIELD_VALUE'] ) ? $row['BD_FIELD_VALUE'] : '';
			$field    = $this->form_field_by_id( $field_id );

			if ( null === $field ) {
				if ( ! $this->is_empty_value( $value ) ) {
					$unresolved[] = $this->field_row_name( $row, $field_id );
				}
				continue;
			}

			$values[ absint( $field->get_id() ) ] = is_string( $value ) && '' !== trim( $value ) ? $field->convert_csv_input( $value ) : $value;
		}

		return $values;
	}

	/**
	 * How the run's notice names a row it skipped: the label it saved, with
	 * the field id when it saved one.
	 *
	 * @param array  $row
	 * @param string $field_id
	 *
	 * @return string
	 */
	private function field_row_name( $row, $field_id ) {

		$label = isset( $row['BD_FIELD'] ) && is_scalar( $row['BD_FIELD'] ) ? trim( (string) $row['BD_FIELD'] ) : '';

		if ( '' === $field_id ) {
			return $label;
		}

		return '' === $label ? '#' . $field_id : $label . ' (#' . $field_id . ')';
	}

	/**
	 * Replace a listing's tags with these names, then read them back (R12).
	 *
	 * @param int      $listing_id
	 * @param string[] $tags
	 *
	 * @return string '' when the listing has exactly these tags, otherwise
	 *                the clause that says what went wrong, for "Listing %1$d
	 *                was created, but %2$s." or "… was saved, but %2$s.".
	 */
	public function set_listing_tags( $listing_id, $tags ) {

		$set = wp_set_post_terms( $listing_id, $tags, self::TAX_TAG, false );

		if ( is_wp_error( $set ) ) {
			/* translators: %s: The error WordPress gave */
			return sprintf( esc_html_x( 'its tags could not be set (%s)', 'Business Directory Plugin', 'uncanny-automator' ), esc_html( rtrim( $set->get_error_message(), '. ' ) ) );
		}

		$saved = wp_get_object_terms( $listing_id, self::TAX_TAG, array( 'fields' => 'tt_ids' ) );

		if ( ! is_array( $set ) || ! is_array( $saved ) || $this->id_set( $set ) !== $this->id_set( $saved ) ) {
			return esc_html_x( 'its tags are not the ones set', 'Business Directory Plugin', 'uncanny-automator' );
		}

		return '';
	}

	/**
	 * Ids as sorted unique integers, for comparing two lists as sets.
	 *
	 * @param array $ids
	 *
	 * @return int[]
	 */
	private function id_set( $ids ) {

		$ids = array_unique( array_map( 'absint', $ids ) );
		sort( $ids );

		return $ids;
	}

	/**
	 * Drop empty-string and empty-array values, keeping integer keys.
	 *
	 * @param array $values
	 *
	 * @return array
	 */
	public function drop_empty_values( $values ) {

		$kept = array();

		foreach ( (array) $values as $key => $value ) {
			if ( $this->is_empty_value( $value ) ) {
				continue;
			}
			$kept[ $key ] = $value;
		}

		return $kept;
	}

	/**
	 * Whether a field value is empty: '' or an empty array.
	 *
	 * @param mixed $value
	 *
	 * @return bool
	 */
	private function is_empty_value( $value ) {
		return is_array( $value ) ? array() === $value : '' === (string) $value;
	}

	/**
	 * A required trigger field's saved value, or null when it is missing or
	 * empty, so the trigger fails closed instead of widening to "Any".
	 *
	 * @param array  $trigger
	 * @param string $option_code
	 *
	 * @return string|null
	 */
	public function required_meta_value( $trigger, $option_code ) {

		if ( ! isset( $trigger['meta'][ $option_code ] ) ) {
			return null;
		}

		$value = (string) $trigger['meta'][ $option_code ];

		return '' === $value ? null : $value;
	}

	/* -------------------------------------------------------------------------
	 * Payments.
	 * ---------------------------------------------------------------------- */

	/**
	 * One attribute of a WPBDP_Payment. The model throws on a name that is not
	 * a column, so the exception never reaches the trigger queue.
	 *
	 * @param object $payment
	 * @param string $name
	 *
	 * @return string
	 */
	public function payment_attr( $payment, $name ) {

		if ( ! is_object( $payment ) ) {
			return '';
		}

		try {
			$value = $payment->{$name};
		} catch ( Exception $e ) {
			return '';
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * When a payment was created. BDP writes created_at to the row on insert
	 * but never back to the object, so a payment saved earlier in the same
	 * request (a free plan completed at checkout) has none until it is read
	 * again.
	 *
	 * @param object $payment
	 *
	 * @return string
	 */
	public function payment_created_at( $payment ) {

		$created_at = $this->payment_attr( $payment, 'created_at' );
		$payment_id = absint( $this->payment_attr( $payment, 'id' ) );

		if ( '' !== $created_at || 0 === $payment_id || ! function_exists( 'wpbdp_get_payment' ) ) {
			return $created_at;
		}

		return $this->payment_attr( wpbdp_get_payment( $payment_id ), 'created_at' );
	}

	/**
	 * The listing id a payment belongs to.
	 *
	 * @param object $payment
	 *
	 * @return int
	 */
	public function payment_listing_id( $payment ) {
		return absint( $this->payment_attr( $payment, 'listing_id' ) );
	}

	/* -------------------------------------------------------------------------
	 * Tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * Listing token definitions.
	 *
	 * @return array
	 */
	public function listing_token_definitions() {
		return $this->tokens()->listing_tokens();
	}

	/**
	 * Listing token values for a listing id.
	 *
	 * @param int $listing_id
	 *
	 * @return array
	 */
	public function hydrate_listing_tokens( $listing_id ) {
		return $this->tokens()->hydrate_listing_tokens( $listing_id );
	}

	/**
	 * Payment token definitions.
	 *
	 * @return array
	 */
	public function payment_token_definitions() {
		return $this->tokens()->payment_tokens();
	}

	/**
	 * Payment token values from a WPBDP_Payment model.
	 *
	 * @param object $payment
	 *
	 * @return array
	 */
	public function hydrate_payment_tokens( $payment ) {
		return $this->tokens()->hydrate_payment_tokens( $payment );
	}

	/**
	 * One trigger token definition.
	 *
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
	 * The shared token groups.
	 *
	 * @return Business_Directory_Plugin_Tokens
	 */
	private function tokens() {

		if ( null === $this->tokens ) {
			$this->tokens = new Business_Directory_Plugin_Tokens( $this );
		}

		return $this->tokens;
	}
}
