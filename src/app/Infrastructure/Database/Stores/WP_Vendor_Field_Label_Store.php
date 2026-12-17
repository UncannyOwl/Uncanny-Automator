<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Vendor_Field_Label_Store;

/**
 * Vendor field labels in `uap_options`: one non-autoloaded option per app,
 * connection and field list, `automator_field_labels_{md5(app, connection, list)}`,
 * holding the labels by field key, and one per app,
 * `automator_field_labels_adopted_{md5(app)}`, holding the connection a take-over
 * confirmed. No trip empties it: the picker caches
 * (`Infrastructure/Cache/Picker_Caches`) never name it.
 *
 * @since 8.3.0
 */
final class WP_Vendor_Field_Label_Store implements Vendor_Field_Label_Store {

	/**
	 * The option, followed by the md5 of the app, the connection and the list.
	 *
	 * @var string
	 */
	public const OPTION = 'automator_field_labels_';

	/**
	 * The adopted connection, followed by the md5 of the app.
	 *
	 * @var string
	 */
	public const ADOPTED_OPTION = 'automator_field_labels_adopted_';

	/**
	 * {@inheritDoc}
	 */
	public function read( string $integration, string $connection_id, string $field_list ): array {

		$labels = automator_get_option( self::name( $integration, $connection_id, $field_list ), array() );

		if ( ! is_array( $labels ) ) {
			return array();
		}

		$read = array();

		foreach ( $labels as $key => $label ) {
			if ( is_string( $label ) && '' !== (string) $key ) {
				$read[ (string) $key ] = $label;
			}
		}

		return $read;
	}

	/**
	 * {@inheritDoc}
	 */
	public function write( string $integration, string $connection_id, string $field_list, array $labels ): bool {
		return true === automator_update_option( self::name( $integration, $connection_id, $field_list ), $labels, false );
	}

	/**
	 * {@inheritDoc}
	 */
	public function adopted_connection( string $integration ): string {

		$connection_id = automator_get_option( self::ADOPTED_OPTION . md5( $integration ), '' );

		return is_string( $connection_id ) ? $connection_id : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function record_adoption( string $integration, string $connection_id ): bool {

		if ( $this->adopted_connection( $integration ) === $connection_id ) {
			return true;
		}

		return true === automator_update_option( self::ADOPTED_OPTION . md5( $integration ), $connection_id, false );
	}

	/**
	 * The option of one field list.
	 *
	 * @param string $integration   The app's slug.
	 * @param string $connection_id The connection.
	 * @param string $field_list          The field list.
	 *
	 * @return string
	 */
	public static function name( string $integration, string $connection_id, string $field_list ): string {
		return self::OPTION . md5( wp_json_encode( array( $integration, $connection_id, $field_list ) ) );
	}
}
