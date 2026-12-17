<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

/**
 * The note of each released event's copies ({@see Mailchimp_Trigger_Move}):
 * whether one copy was held, or the event already ran. Mailchimp sends the
 * hand-pasted webhook's copy and the platform's copy in the same second, so
 * "has it been seen, and if not, it is mine" is one step in the database.
 *
 * Each event is one row in `uap_options`, `automator_mailchimp_copy_` and 40
 * hex of its copy key, valued `{expiry, 10 digits}|{state}`: `held:site`,
 * `held:platform` or `ran`. A copy takes the event with an `INSERT IGNORE` on
 * the unique `option_name`, which inserts for exactly one request whatever
 * object cache the site runs; a copy that finds the row moves it on with an
 * `UPDATE` on its exact value, which changes it for exactly one request. A
 * state only moves forward (none, held, ran), so a lost race reads again and
 * meets a later state. The rows are read and written only here, in SQL, never
 * through the options API, so no cache holds them. Disconnect deletes them
 * with the other `automator_mailchimp_` options.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Copy_Note {

	/** The rows' name, followed by 40 hex of the copy key. */
	const PREFIX = 'automator_mailchimp_copy_';

	/** How long a note lives: far longer than Mailchimp takes to send one event to two addresses. */
	const SECONDS = 6 * HOUR_IN_SECONDS;

	/** The state of an event that ran. */
	const RAN = 'ran';

	/**
	 * Every lost race meets a later state; none, held, ran, and one expiry give at most four tries.
	 */
	const TRIES = 4;

	/**
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * @var callable(): int
	 */
	private $now;

	/**
	 * @param \wpdb|null    $wpdb The site's database.
	 * @param callable|null $now  Returns the time.
	 */
	public function __construct( $wpdb = null, $now = null ) {
		$this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
		$this->now  = $now ?? 'time';
	}

	/**
	 * Note a copy of an event, and say whether it runs the event.
	 *
	 * The copy of the route that runs the event now ($runs) runs it unless the event already ran. A copy of the
	 * other route is held, unless the other route's copy was held already: then the move changed between the two
	 * copies, and this one runs it.
	 *
	 * @param string $key   The event's copy key ({@see Mailchimp_Trigger_Events::copy_key()}).
	 * @param string $route Mailchimp_Trigger_Move::ROUTE_SITE or ::ROUTE_PLATFORM.
	 * @param bool   $runs  Whether the move names this route for the event now.
	 *
	 * @return bool
	 */
	public function claim( $key, $route, $runs ) {
		$name  = self::PREFIX . substr( (string) $key, 0, 40 );
		$mine  = $runs ? self::RAN : 'held:' . $route;
		$found = false;

		for ( $try = 0; $try < self::TRIES; $try++ ) {
			$now = (int) ( $this->now )();
			if ( $this->insert( $name, self::value( $now + self::SECONDS, $mine ) ) ) {
				return $runs;
			}

			$stored = $this->read( $name );
			if ( null === $stored ) {
				continue;
			}
			$found = true;

			list( $expires, $state ) = self::parse( $stored );
			if ( $expires <= $now ) {
				$this->delete_if_unchanged( $name, $stored );
				continue;
			}

			if ( self::RAN === $state || ( ! $runs && 'held:' . $route === $state ) ) {
				return false;
			}

			if ( $this->replace_if_unchanged( $name, $stored, self::value( $expires, self::RAN ) ) ) {
				return true;
			}
		}

		// A row that could never be written nor read: no note can be kept, so the route the move names runs it.
		return $found ? false : $runs;
	}

	/**
	 * Delete the notes past their life.
	 *
	 * @return void
	 */
	public function clear_expired() {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rows only this class writes and reads, never through the options API.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}uap_options WHERE option_name LIKE %s AND option_value < %s",
				$wpdb->esc_like( self::PREFIX ) . '%',
				self::value( (int) ( $this->now )() + 1, '' )
			)
		);
	}

	/**
	 * Insert the row unless it exists.
	 *
	 * @param string $name  The row.
	 * @param string $value Its value.
	 *
	 * @return bool Whether this request inserted it.
	 */
	private function insert( $name, $value ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert-if-absent on the unique option_name; never read through the options API, so no cache holds it.
		return 1 === (int) $wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO {$wpdb->prefix}uap_options (option_name, option_value, autoload, type) VALUES (%s, %s, 'no', 'string')",
				$name,
				$value
			)
		);
	}

	/**
	 * The row's value, from the table.
	 *
	 * @param string $name The row.
	 *
	 * @return string|null Null when there is none.
	 */
	private function read( $name ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a row only this class writes.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->prefix}uap_options WHERE option_name = %s", $name ) );

		return is_string( $value ) ? $value : null;
	}

	/**
	 * Replace the row's value only while it is the one read.
	 *
	 * @param string $name   The row.
	 * @param string $stored The value read.
	 * @param string $value  The new value.
	 *
	 * @return bool Whether this request changed it.
	 */
	private function replace_if_unchanged( $name, $stored, $value ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-set on one row only this class writes.
		return 1 === (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}uap_options SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s",
				$value,
				$name,
				$stored
			)
		);
	}

	/**
	 * Delete the row only while its value is the one read.
	 *
	 * @param string $name   The row.
	 * @param string $stored The value read.
	 *
	 * @return void
	 */
	private function delete_if_unchanged( $name, $stored ) {
		$wpdb = $this->wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete on one row only this class writes.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->prefix}uap_options WHERE option_name = %s AND BINARY option_value = %s",
				$name,
				$stored
			)
		);
	}

	/**
	 * A row's value: the expiry, zero-padded so values sort by it, and the state.
	 *
	 * @param int    $expires When the note ends.
	 * @param string $state   The state.
	 *
	 * @return string
	 */
	private static function value( $expires, $state ) {
		return sprintf( '%010d|%s', $expires, $state );
	}

	/**
	 * @param string $stored A row's value.
	 *
	 * @return array{0: int, 1: string} The expiry (0 when unreadable) and the state.
	 */
	private static function parse( $stored ) {
		$parts = explode( '|', $stored, 2 );

		return array( ctype_digit( $parts[0] ) ? (int) $parts[0] : 0, $parts[1] ?? '' );
	}
}
