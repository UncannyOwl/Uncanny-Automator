<?php
/**
 * Google Sheets Trigger Targets
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The complete list of sheets this site asks the platform to watch, built from
 * every live Google Sheets row trigger on a sheet of the connected Google
 * account ({@see Google_Sheet_Account_Sheets}): one on the
 * linked list, or any while the connection opens every spreadsheet. A
 * trigger on another sheet, such as one a previous account linked, is left
 * out, and its watched sheet says to pick it.
 *
 * The platform keeps one target for each spreadsheet, tab, header row and set of
 * key columns on a site, so the recipes on those four share one target: its
 * watched headers and its event types are the union of theirs. Each recipe then
 * runs only for its own columns (Google_Sheet_Row_Match).
 *
 * @since 8.3.0
 */
final class Google_Sheet_Trigger_Targets {

	/** The platform takes at most this many watched headers in one target. */
	public const MAX_WATCHED_HEADERS = 256;

	/** The platform takes a spreadsheet id or a header of at most this many bytes. */
	private const MAX_LABEL_BYTES = 255;

	/** The platform takes a tab id of at most this. */
	private const MAX_TAB_ID = 2147483647;

	/** @var Google_Sheet_Helpers */
	private $helpers;

	/** @var callable( string ): void */
	private $log;

	/**
	 * @param Google_Sheet_Helpers|null $helpers Reads a trigger's settings.
	 * @param callable|null             $log     Receives one line for each trigger or target left out.
	 */
	public function __construct( $helpers = null, $log = null ) {
		$this->helpers = $helpers ?? new Google_Sheet_Helpers( Google_Sheet_Integration::get_config() );
		$this->log     = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Sheet_Trigger_Targets', true );
		};
	}

	/**
	 * The complete target list from the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * The target list for recipes as recipes_from_trigger_code() returns them,
	 * by trigger code. Sorted by client_target_key, so the same triggers give the
	 * same list in any order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $this->groups( $recipes_by_code ) );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each target of the live recipes, by client_target_key: what the site
	 * owner calls it, whether the connected account has not linked it, whether
	 * the per-site limit leaves it out of the list, and which of the
	 * platform's bounds refuses it.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{name: string, spreadsheet: string, not_linked: bool, over_limit: bool, refused: array{reason: string, header: string}|null, recipes: int[]}>
	 */
	public function collect_sheets() {
		return $this->sheets( $this->live_recipes() );
	}

	/**
	 * The names the builder saved with the live recipes' row triggers.
	 *
	 * @since 8.3.0
	 *
	 * @return array{spreadsheets: array<string, string>, tabs: array<string, array<int, string>>}
	 */
	public function collect_names() {
		return $this->names( $this->live_recipes() );
	}

	/**
	 * The names the builder saved with the same recipes' row triggers: each
	 * spreadsheet's by its id, and each tab's by its spreadsheet's id and its
	 * own. A spreadsheet or tab saved with no name is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array{spreadsheets: array<string, string>, tabs: array<string, array<int, string>>}
	 */
	public function names( array $recipes_by_code ) {
		$names = array(
			'spreadsheets' => array(),
			'tabs'         => array(),
		);

		foreach ( $recipes_by_code as $recipes ) {
			foreach ( (array) $recipes as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$meta        = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();
					$spreadsheet = isset( $meta['GSSPREADSHEET'] ) && is_string( $meta['GSSPREADSHEET'] ) ? $meta['GSSPREADSHEET'] : '';
					$tab         = $this->helpers->tab_id( $meta );

					if ( '' === $spreadsheet ) {
						continue;
					}

					if ( isset( $meta['GSSPREADSHEET_readable'] ) && is_string( $meta['GSSPREADSHEET_readable'] ) && '' !== $meta['GSSPREADSHEET_readable'] ) {
						$names['spreadsheets'][ $spreadsheet ] = $meta['GSSPREADSHEET_readable'];
					}

					if ( null !== $tab && isset( $meta['GSWORKSHEET_readable'] ) && is_string( $meta['GSWORKSHEET_readable'] ) && '' !== $meta['GSWORKSHEET_readable'] ) {
						$names['tabs'][ $spreadsheet ][ $tab ] = $meta['GSWORKSHEET_readable'];
					}
				}
			}
		}

		return $names;
	}

	/**
	 * The live recipes of each row trigger code.
	 *
	 * @return array
	 */
	private function live_recipes() {
		return array(
			'GOOGLESHEET_ROW_ADDED'   => Automator()->get->recipes_from_trigger_code( 'GOOGLESHEET_ROW_ADDED' ),
			'GOOGLESHEET_ROW_UPDATED' => Automator()->get->recipes_from_trigger_code( 'GOOGLESHEET_ROW_UPDATED' ),
		);
	}

	/**
	 * Each target of the same recipes, by client_target_key and sorted as
	 * build() sorts. Its name is the spreadsheet and worksheet names the
	 * builder saved with a trigger (their ids when it saved none), then the key
	 * columns; `spreadsheet` is the spreadsheet's id. `not_linked` is true for
	 * a target on a sheet the connected account has not linked, which the list
	 * leaves out whatever else holds; such a target holds no events and is
	 * never refused. `over_limit` is true for a target the list leaves out
	 * because the set already holds as many events as the platform takes.
	 * `refused` is null for a target the platform's bounds take, and otherwise
	 * says which one refuses it (refusal()); such a target holds no events, so
	 * it is never over the limit. Nothing is logged: build() logs what it
	 * leaves out.
	 *
	 * @since 8.3.0
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array{name: string, spreadsheet: string, not_linked: bool, over_limit: bool, refused: array{reason: string, header: string}|null, recipes: int[]}>
	 */
	public function sheets( array $recipes_by_code ) {
		$groups     = $this->groups( $recipes_by_code );
		$set        = $this->complete_set( $groups );
		$over_limit = array_flip( $set['over_limit'] );

		$sheets = array();
		foreach ( $groups as $group ) {
			$key            = $this->client_target_key( $group['identity'] );
			$sheets[ $key ] = array(
				'name'        => sprintf( '%1$s › %2$s (%3$s)', $group['spreadsheet_name'], $group['tab_name'], implode( ', ', $group['keys'] ) ),
				'spreadsheet' => $group['spreadsheet'],
				'not_linked'  => $group['not_linked'],
				'over_limit'  => isset( $over_limit[ $key ] ),
				'refused'     => $set['refused'][ $key ] ?? null,
				'recipes'     => $this->sorted_ids( $group['recipes'] ),
			);
		}
		ksort( $sheets, SORT_STRING );

		return $sheets;
	}

	/**
	 * The complete set the groups make: the targets, sorted and within the
	 * platform's bounds; the keys of the targets past the per-site limit; the
	 * bound that refuses each other target, by its key; and one line for each
	 * target or group of targets left out, for the log. A target on a sheet
	 * the account has not linked is left out first. One target the bounds
	 * refuse must not hold back the others.
	 *
	 * @param array $groups The live triggers grouped by target.
	 *
	 * @return array{targets: array, over_limit: string[], refused: array<string, array{reason: string, header: string}>, left_out: string[]}
	 */
	private function complete_set( array $groups ) {
		$targets  = array();
		$refused  = array();
		$left_out = array();
		foreach ( $groups as $group ) {
			if ( $group['not_linked'] ) {
				$left_out[] = sprintf( 'Google Sheets target for spreadsheet %s, tab %d left out: the connected Google account has not linked it.', $group['spreadsheet'], $group['tab'] );
				continue;
			}
			$target = $this->target( $group );
			try {
				Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
			} catch ( \InvalidArgumentException $refusal ) {
				$refused[ $target['client_target_key'] ] = $this->refusal( $target['configuration'] );
				$left_out[]                              = sprintf( 'Google Sheets target for spreadsheet %s, tab %d left out: %s', $group['spreadsheet'], $group['tab'], $refusal->getMessage() );
				continue;
			}
			$targets[ $target['client_target_key'] ] = $target;
		}
		ksort( $targets, SORT_STRING );

		$set             = ( new Trigger_Target_Limits( 'google_sheets' ) )->keep( array_values( $targets ), 'Google Sheets' );
		$set['refused']  = $refused;
		$set['left_out'] = array_merge( $left_out, $set['left_out'] );

		return $set;
	}

	/**
	 * The live triggers grouped by sheet, tab, header row and key columns.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	private function groups( array $recipes_by_code ) {
		$events = array(
			'GOOGLESHEET_ROW_ADDED'   => 'row.added',
			'GOOGLESHEET_ROW_UPDATED' => 'row.updated',
		);
		$linked = ( new Google_Sheet_Account_Sheets( $this->helpers ) )->ids();

		$groups = array();
		foreach ( $events as $code => $event ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $groups, $trigger, $event, absint( $recipe['ID'] ?? 0 ), $linked );
				}
			}
		}

		return $groups;
	}

	/**
	 * Add one trigger's sheet, tab, key columns and watched columns to its group;
	 * a trigger with a missing piece is left out.
	 *
	 * @param array                    $groups  Groups by sheet, tab, header row and key columns.
	 * @param mixed                    $trigger One live trigger.
	 * @param string                   $event   Its event type.
	 * @param int                      $recipe  Its recipe's id.
	 * @param array<string, true>|null $linked  The account's sheets, by id; null when any sheet is.
	 *
	 * @return void
	 */
	private function add( array &$groups, $trigger, $event, $recipe, $linked ) {
		$meta        = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();
		$spreadsheet = isset( $meta['GSSPREADSHEET'] ) && is_string( $meta['GSSPREADSHEET'] ) ? $meta['GSSPREADSHEET'] : '';
		$keys        = $this->helpers->key_headers( $meta );
		$tab         = $this->helpers->tab_id( $meta );
		$watched     = $this->helpers->watched_headers( $meta );

		if ( '' === $spreadsheet || array() === $keys || null === $tab || array() === $watched ) {
			return;
		}

		$identity = wp_json_encode( array( $spreadsheet, $tab, 1, $keys ) );
		if ( ! isset( $groups[ $identity ] ) ) {
			$groups[ $identity ] = array(
				'spreadsheet'      => $spreadsheet,
				'tab'              => $tab,
				'keys'             => $keys,
				'identity'         => $identity,
				'not_linked'       => null !== $linked && ! isset( $linked[ $spreadsheet ] ),
				'watched'          => array(),
				'events'           => array(),
				'recipes'          => array(),
				'spreadsheet_name' => $spreadsheet,
				'tab_name'         => (string) $tab,
			);
		}

		$readable = array(
			'spreadsheet_name' => 'GSSPREADSHEET_readable',
			'tab_name'         => 'GSWORKSHEET_readable',
		);
		foreach ( $readable as $name => $code ) {
			if ( isset( $meta[ $code ] ) && is_string( $meta[ $code ] ) && '' !== $meta[ $code ] ) {
				$groups[ $identity ][ $name ] = $meta[ $code ];
			}
		}

		$groups[ $identity ]['watched']          = array_merge( $groups[ $identity ]['watched'], $watched );
		$groups[ $identity ]['events'][ $event ] = $event;
		if ( 0 < $recipe ) {
			$groups[ $identity ]['recipes'][ $recipe ] = $recipe;
		}
	}

	/**
	 * Recipe ids, each once, in ascending order.
	 *
	 * @param int[] $ids Recipe ids.
	 *
	 * @return int[]
	 */
	private function sorted_ids( array $ids ) {
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}

	/**
	 * One group as the platform's target.
	 *
	 * @param array $group One sheet, tab and set of key columns, with the union of its triggers.
	 *
	 * @return array
	 */
	private function target( array $group ) {
		$watched = array_values( array_unique( $group['watched'] ) );
		sort( $watched, SORT_STRING );
		$events = array_values( $group['events'] );
		sort( $events, SORT_STRING );

		return array(
			'client_target_key' => $this->client_target_key( $group['identity'] ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version'  => 2,
				'spreadsheet_id'  => $group['spreadsheet'],
				'tab_id'          => $group['tab'],
				'header_row'      => 1,
				'key_headers'     => $group['keys'],
				'watched_headers' => $watched,
			),
		);
	}

	/**
	 * Which bound refuses a target the platform refuses
	 * (Trigger_Intent_Snapshot::canonical_targets() decides that it does), in
	 * this order: its spreadsheet id, its tab id, the first key or watched
	 * header the platform can't take as a label (before the count, since
	 * renaming one column is the smaller fix), then more watched headers than
	 * it takes. `configuration` for a refusal none of these explains.
	 *
	 * @param array $configuration The refused target's configuration.
	 *
	 * @return array{reason: string, header: string}
	 */
	private function refusal( array $configuration ) {
		$header = null;
		foreach ( array_merge( $configuration['key_headers'], $configuration['watched_headers'] ) as $candidate ) {
			if ( ! $this->is_label( $candidate ) ) {
				$header = $candidate;
				break;
			}
		}

		$reason = 'configuration';
		if ( ! $this->is_label( $configuration['spreadsheet_id'] ) ) {
			$reason = 'spreadsheet_id';
		} elseif ( self::MAX_TAB_ID < $configuration['tab_id'] ) {
			$reason = 'tab_id';
		} elseif ( null !== $header ) {
			$reason = 'header';
		} elseif ( self::MAX_WATCHED_HEADERS < count( $configuration['watched_headers'] ) ) {
			$reason = 'watched_headers';
		}

		return array(
			'reason' => $reason,
			'header' => 'header' === $reason ? $header : '',
		);
	}

	/**
	 * Whether the platform takes a value as a label: 1 to 255 bytes of UTF-8
	 * with no control character.
	 *
	 * @param string $value A spreadsheet id or a header.
	 *
	 * @return bool
	 */
	private function is_label( $value ) {
		return '' !== $value && self::MAX_LABEL_BYTES >= strlen( $value )
			&& 1 === preg_match( '//u', $value ) && 0 === preg_match( '/[\x00-\x1f\x7f]/', $value );
	}

	/**
	 * A target's key: `gs2-` and 40 hex characters of a hash of its sheet, tab,
	 * header row and sorted key columns.
	 *
	 * @param string $identity The group's identity, as JSON.
	 *
	 * @return string
	 */
	private function client_target_key( $identity ) {
		return 'gs2-' . substr( hash( 'sha256', $identity ), 0, 40 );
	}
}
