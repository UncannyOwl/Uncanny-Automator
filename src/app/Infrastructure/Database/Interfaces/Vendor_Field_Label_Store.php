<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

/**
 * Where the site keeps the readable names of an app's fields, per app,
 * connection and field list, as the last successful read of that list gave
 * them ({@see \Uncanny_Automator\App\Infrastructure\Cache\Vendor_Field_Labels}).
 *
 * @since 8.3.0
 */
interface Vendor_Field_Label_Store {

	/**
	 * The labels kept for one field list, by field key; none when nothing was kept.
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The connection the list was read through, '' for none.
	 * @param string $field_list          The field list.
	 *
	 * @return array<string, string>
	 */
	public function read( string $integration, string $connection_id, string $field_list ): array;

	/**
	 * Replace the labels kept for one field list.
	 *
	 * @param string                $integration   The app's slug.
	 * @param string                $connection_id The connection the list was read through, '' for none.
	 * @param string                $field_list          The field list.
	 * @param array<string, string> $labels        The labels, by field key.
	 *
	 * @return bool Whether the database took the write.
	 */
	public function write( string $integration, string $connection_id, string $field_list, array $labels ): bool;

	/**
	 * The connection a take-over confirmed as the account the site's reads named before it held one; '' for none.
	 *
	 * @param string $integration The app's slug.
	 *
	 * @return string
	 */
	public function adopted_connection( string $integration ): string;

	/**
	 * Record the connection a take-over confirmed.
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The confirmed connection.
	 *
	 * @return bool Whether the database took the write.
	 */
	public function record_adoption( string $integration, string $connection_id ): bool;
}
