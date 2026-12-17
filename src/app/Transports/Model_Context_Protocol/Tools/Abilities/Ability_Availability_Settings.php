<?php
/**
 * Which WordPress abilities the site owner has switched off for Uncanny Agent and connected MCP clients.
 *
 * @package Uncanny_Automator
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\Tools\Abilities;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change_Busy_Exception;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\Tools\Mcp_Settings_Guard;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\Tools\Protected_Setting_Refused;

/**
 * Stores the abilities a site owner has switched off.
 *
 * Abilities registered by other plugins start switched ON, as they do for
 * every other WordPress caller. A plugin that does not want an ability used
 * by AI apps opts out with `mcp.public = false`; WordPress permission
 * callbacks and credential scopes still apply to each run. Only the
 * disabled set is stored.
 */
final class Ability_Availability_Settings {

	/**
	 * Option holding the sorted list of disabled ability names.
	 */
	public const OPTION_NAME = 'automator_mcp_disabled_abilities';

	/**
	 * Normalized names, cached until the WordPress option changes.
	 *
	 * @var string[]|null
	 */
	private ?array $disabled = null;

	/**
	 * Raw option value that produced the normalized cache.
	 *
	 * @var mixed
	 */
	private $cached_option = null;

	/**
	 * Ability names switched off.
	 *
	 * @return string[] Sorted, unique names such as "woocommerce/products-query".
	 */
	public function get_disabled_abilities(): array {
		// WordPress owns option-cache eviction on add/update/delete. Compare its
		// cached value so another settings instance or native option write cannot
		// leave this normalized cache stale. Unchanged reads do not re-normalize.
		$stored = get_option( self::OPTION_NAME, array() );
		if ( null === $this->disabled || $stored !== $this->cached_option ) {
			$this->disabled      = self::normalize( $stored );
			$this->cached_option = $stored;
		}

		return $this->disabled;
	}

	/**
	 * Whether an ability has been switched on.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	public function is_enabled( string $name ): bool {
		return ! in_array( $name, $this->get_disabled_abilities(), true );
	}

	/**
	 * Switch one ability on or off.
	 *
	 * @param string $name    Ability name.
	 * @param bool   $enabled True to expose it.
	 * @return bool Whether the requested state is saved.
	 */
	public function set_enabled( string $name, bool $enabled ): bool {
		return $this->change(
			static function ( array $current ) use ( $name, $enabled ): array {
				return $enabled
					? array_diff( $current, array( $name ) )
					: array_merge( $current, array( $name ) );
			}
		);
	}

	/**
	 * Replace the disabled set.
	 *
	 * @param array $names Ability names to withhold.
	 * @return bool Whether the requested state is saved.
	 */
	public function set_disabled_abilities( array $names ): bool {
		return $this->change(
			static function () use ( $names ): array {
				return $names;
			}
		);
	}

	/**
	 * Save the set the callback returns for what the database holds now, under the option's lock.
	 *
	 * Two switches flipped together keep both, and a read the database did not answer saves nothing: it never
	 * reads as "no ability is off", which would switch every disabled ability back on.
	 *
	 * @param callable $next Takes the stored set and returns the one to save.
	 * @return bool Whether the requested state is saved.
	 *
	 * @throws Protected_Setting_Refused When an AI app tries it.
	 */
	private function change( callable $next ): bool {
		Mcp_Settings_Guard::refuse_change( self::OPTION_NAME );

		$decided = false;

		try {
			$saved = Locked_Option_Change::for_wordpress()->change(
				self::OPTION_NAME,
				static function ( $stored ) use ( $next, &$decided ): array {
					$decided = true;

					return self::normalize( $next( self::normalize( $stored ) ) );
				},
				array(),
				false,
				false
			);
		} catch ( Locked_Option_Change_Busy_Exception $not_saved ) {
			return false;
		} catch ( RuntimeException $failure ) {
			// Once the change was decided, only a listener on the option's own hooks can throw: the write is
			// saved, and the caller hears of the exception as it did from update_option().
			if ( $decided ) {
				throw $failure;
			}

			return false;
		}

		$this->disabled      = $saved;
		$this->cached_option = $saved;

		return true;
	}

	/**
	 * Reduce stored or submitted values to a sorted, unique list of names.
	 *
	 * @param mixed $value Raw list.
	 * @return string[]
	 */
	private static function normalize( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		$names = array();

		foreach ( $value as $name ) {
			if ( ! is_string( $name ) ) {
				continue;
			}

			$name = trim( $name );

			if ( '' !== $name ) {
				$names[ $name ] = true;
			}
		}

		$names = array_keys( $names );
		sort( $names, SORT_STRING );

		return $names;
	}
}
