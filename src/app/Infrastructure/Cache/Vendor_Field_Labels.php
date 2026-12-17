<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Cache;

use InvalidArgumentException;
use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Vendor_Field_Label_Store;

/**
 * The readable names of an app's fields, for tokens: what turns a vendor's
 * field key into the name a person knows (`cf-shirt` → "Shirt size").
 *
 * Kept per app, connection and field list, as each successful read of that
 * list gave them: an app remembers what a picker read or a sync read
 * ({@see remember()}), and a token looks a key up ({@see label()}), which falls
 * back to the key itself when nothing names it. A read adds and renames;
 * it never forgets a key it no longer lists, so a token for an event about a
 * field deleted since still reads its last name. The names kept before the
 * site held a connection belong to the account a take-over adopts: once the
 * take-over confirms a connection ({@see adopt()}), that connection reads
 * them until its first read, which takes them over and adds its own. Any
 * other connection starts with its own names.
 *
 * Not a picker cache: no trip ({@see Picker_Cache_Trips}) empties it, so a
 * purge that makes a picker read again never takes the names from a token.
 *
 * Reached through `automator_vendor_field_labels()`.
 *
 * @since 8.3.0
 */
final class Vendor_Field_Labels {

	/**
	 * @var Vendor_Field_Label_Store|null
	 */
	private ?Vendor_Field_Label_Store $store;

	/**
	 * @param Vendor_Field_Label_Store|null $store The records; the site's when not given.
	 */
	public function __construct( ?Vendor_Field_Label_Store $store = null ) {
		$this->store = $store;
	}

	/**
	 * Remember the labels a successful read of a field list gave. Keys it
	 * doesn't list keep the label they had; nothing is written when no label
	 * changed.
	 *
	 * @param string             $integration   The app's slug.
	 * @param string             $connection_id The connection the list was read through, '' for none.
	 * @param string             $field_list          The field list, as the app names it (`custom_fields`, `form:123`).
	 * @param array<mixed,mixed> $labels        The labels, by field key; an empty key or label is skipped.
	 *
	 * @return bool Whether the labels are kept: true once written, or when nothing changed; false when the database
	 *              refused the write.
	 *
	 * @throws InvalidArgumentException When the app or the list is empty.
	 */
	public function remember( string $integration, string $connection_id, string $field_list, array $labels ): bool {

		$integration = strtolower( self::required( $integration, 'An app' ) );
		$field_list  = self::required( $field_list, 'A field list' );
		$kept        = $this->store()->read( $integration, $connection_id, $field_list );
		$merged      = $kept;
		$taken_over  = array();

		// The adopted connection's first read takes over the names kept before the site held one, and adds to them.
		if ( array() === $kept && $this->is_adopted( $integration, $connection_id ) ) {
			$taken_over = $this->store()->read( $integration, '', $field_list );
			$merged     = $taken_over;
		}

		foreach ( $labels as $key => $label ) {
			$key   = trim( (string) $key );
			$label = is_scalar( $label ) ? trim( (string) $label ) : '';

			if ( '' !== $key && '' !== $label ) {
				$merged[ $key ] = $label;
			}
		}

		if ( $merged === $kept ) {
			return true;
		}

		if ( ! $this->store()->write( $integration, $connection_id, $field_list, $merged ) ) {
			return false;
		}

		// Taken over: they are this connection's now.
		if ( array() !== $taken_over ) {
			$this->store()->write( $integration, '', $field_list, array() );
		}

		return true;
	}

	/**
	 * The label of one field, or the key itself when nothing names it.
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The connection.
	 * @param string $field_list          The field list.
	 * @param string $key           The field key.
	 *
	 * @return string
	 */
	public function label( string $integration, string $connection_id, string $field_list, string $key ): string {

		$labels = $this->labels( $integration, $connection_id, $field_list );

		return $labels[ $key ] ?? $key;
	}

	/**
	 * Every label kept for one field list, by field key.
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The connection.
	 * @param string $field_list          The field list.
	 *
	 * @return array<string, string>
	 */
	public function labels( string $integration, string $connection_id, string $field_list ): array {

		$integration = strtolower( trim( $integration ) );
		$field_list  = trim( $field_list );

		if ( '' === $integration || '' === $field_list ) {
			return array();
		}

		$labels = $this->store()->read( $integration, $connection_id, $field_list );

		// The adopted connection, before its first read, reads what the site's reads named before it held one:
		// the /v2 sign-in the take-over adopted is the same account.
		if ( array() === $labels && $this->is_adopted( $integration, $connection_id ) ) {
			$labels = $this->store()->read( $integration, '', $field_list );
		}

		return $labels;
	}

	/**
	 * Bind the names kept before the site held a connection to the connection a take-over confirmed: the same
	 * account, signed in again on the platform. Called by the take-over when it confirms
	 * (`App_Account_Adoption`).
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The confirmed connection.
	 *
	 * @return bool Whether the binding is kept.
	 *
	 * @throws InvalidArgumentException When the app or the connection is empty.
	 */
	public function adopt( string $integration, string $connection_id ): bool {
		return $this->store()->record_adoption( strtolower( self::required( $integration, 'An app' ) ), self::required( $connection_id, 'A connection' ) );
	}

	/**
	 * Whether a connection is the one a take-over confirmed for the app.
	 *
	 * @param string $integration   The app's slug, lower case.
	 * @param string $connection_id The connection.
	 *
	 * @return bool
	 */
	private function is_adopted( string $integration, string $connection_id ): bool {
		return '' !== $connection_id && $this->store()->adopted_connection( $integration ) === $connection_id;
	}

	/**
	 * The records.
	 *
	 * @return Vendor_Field_Label_Store
	 */
	private function store(): Vendor_Field_Label_Store {
		return $this->store ?? Database::get_vendor_field_label_store();
	}

	/**
	 * A required name, trimmed.
	 *
	 * @param string $value The value.
	 * @param string $what  What it names, for the error.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is empty.
	 */
	private static function required( string $value, string $what ): string {

		$value = trim( $value );

		if ( '' === $value ) {
			throw new InvalidArgumentException( esc_html( $what . ' is required to remember field labels.' ) );
		}

		return $value;
	}
}
