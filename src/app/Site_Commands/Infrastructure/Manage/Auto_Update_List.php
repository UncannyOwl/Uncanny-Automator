<?php
/**
 * Puts one plugin or theme in WordPress's list of automatic updates, or takes it out.
 *
 * @package Uncanny_Automator
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Site_Commands\Infrastructure\Manage;

use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change_Refused_Exception;
use Uncanny_Automator\App\Site_Commands\Domain\Command_Error;

/**
 * `auto_update_plugins` and `auto_update_themes` are network (site) options WordPress's own screens change as well.
 * The list is changed from what the database holds now, under the option's lock ({@see Locked_Option_Change::for_network()}):
 * a read the database did not answer changes nothing, where an empty list would wipe every other entry, and an entry
 * another request added since is kept.
 *
 * @since 8.3.0
 */
final class Auto_Update_List {

	/** The item was put in the list or taken out. */
	public const CHANGED = 'changed';

	/** The item was already as asked. */
	public const ALREADY = 'already';

	/** WordPress's update filters kept the list as it was, or left the item out of (or in) it: nothing was saved. */
	public const VETOED = 'vetoed';

	/**
	 * Put an item in the list or take it out. An item already as asked changes nothing.
	 *
	 * The change passes the filters core applies before it saves a site option ({@see Locked_Option_Change}), so a host
	 * or plugin that vetoes a change to the list still can. What it reports is the saved list: code that filters how
	 * WordPress reads the option (`option_*`, `site_option_*`) is not detected, and the commands name any such filter
	 * they can see.
	 *
	 * @param string $option  `auto_update_plugins` or `auto_update_themes`.
	 * @param string $item    Plugin file or theme folder.
	 * @param bool   $enabled Whether it is to be in the list.
	 *
	 * @return string {@see self::CHANGED}, {@see self::ALREADY}, or {@see self::VETOED}.
	 *
	 * @throws Command_Error When the list could not be read, is busy, or the change could not be confirmed (the write may have been kept).
	 */
	public static function set( string $option, string $item, bool $enabled ): string {

		$result = self::CHANGED;

		try {
			Locked_Option_Change::for_network()->change(
				$option,
				static function ( $stored ) use ( $item, $enabled, &$result ) {
					$list = is_array( $stored ) ? array_values( array_filter( $stored, 'is_string' ) ) : array();

					if ( in_array( $item, $list, true ) === $enabled ) {
						$result = self::ALREADY;
						return $stored;
					}

					return array_values( array_unique( $enabled ? array_merge( $list, array( $item ) ) : array_diff( $list, array( $item ) ) ) );
				},
				false,
				false,
				false,
				// Checked inside the lock, before anything is written: a filter that rewrote the list must leave the item as asked.
				static function ( $filtered ) use ( $item, $enabled ) {
					return is_array( $filtered ) && in_array( $item, $filtered, true ) === $enabled;
				}
			);
		} catch ( Locked_Option_Change_Refused_Exception $refused ) {
			return self::VETOED;
		} catch ( RuntimeException $unchanged ) {
			throw new Command_Error( 'The list of automatic updates could not be changed now: it could not be read, another request is changing it, or the change could not be confirmed. Check the setting, then run the command again; repeating it is safe.' );
		}

		return $result;
	}
}
