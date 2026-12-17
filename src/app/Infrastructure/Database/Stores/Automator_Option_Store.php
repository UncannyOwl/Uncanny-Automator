<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Locked_Option_Store;
use Uncanny_Automator\Automator_Option_Formatter;

/**
 * Options kept by Automator's option layer (`automator_get_option()`): the `uap_options` table, with a
 * `wp_options` row from before the move read in its place.
 *
 * @since 8.3.0
 */
final class Automator_Option_Store implements Locked_Option_Store {

	/**
	 * Automator's own options have no update filters.
	 *
	 * @inheritDoc
	 */
	public function filter_update( string $option, $value, $old ) {

		return $value;
	}

	/**
	 * @inheritDoc
	 */
	public function read( string $option ): ?string {

		return automator_options()->get_stored_value_strictly( $option );
	}

	/**
	 * @inheritDoc
	 */
	public function decode( string $raw, string $option ) {

		return Automator_Option_Formatter::format_value( $raw, null, null, $option );
	}

	/**
	 * @inheritDoc
	 */
	public function encode( $value ): string {

		return (string) maybe_serialize( Automator_Option_Formatter::encode_value( $value ) );
	}

	/**
	 * @inheritDoc
	 */
	public function insert( string $option, $value, bool $autoload ): bool {

		return automator_options()->add_option( $option, $value, $autoload, false );
	}

	/**
	 * @inheritDoc
	 */
	public function update_if_unchanged( string $option, $value, string $raw ): bool {

		return automator_options()->update_option_if_unchanged( $option, $value, $raw );
	}

	/**
	 * @inheritDoc
	 */
	public function delete_if_unchanged( string $option, string $raw ): bool {

		return automator_options()->delete_option_if_unchanged( $option, $raw );
	}

	/**
	 * @inheritDoc
	 */
	public function forget( string $option ): void {

		automator_options()->forget_cached( $option );
	}

	/**
	 * @inheritDoc
	 */
	public function announce( string $option, string $kind, $before, $after ): void {

		// Automator's hooks have only ever fired for a stored value, not for a delete.
		if ( self::DELETE === $kind ) {
			return;
		}

		Dispatcher::action( "automator_update_option_{$option}", $option, $after );
		Dispatcher::action( 'automator_updated_option', $option, $after );
	}
}
