<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;

/**
 * Class Google_File_Trigger_Targets
 *
 * The complete list of files and folders a Google file app (Drive, Docs, Slides) asks the platform to watch, built
 * from the app's live file triggers.
 *
 * One target for each file or folder a live trigger holds, `{"schema_version": 1, "kind": "file"|"folder",
 * "file_id": "<id>"}`, with the union of its triggers' event types; each recipe then runs only for its own events
 * (Google_File_Trigger_Helpers::google_event_matches()). Whether a value is a file or a folder comes from the
 * account's lists: a value no list holds any more (removed on the settings page, trashed by a step) is left out,
 * since the site can't say which it is, and the settings page says so.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class Google_File_Trigger_Targets {

	/**
	 * What each file trigger is about, and the platform's events that run it. "Deleted" takes the trash and a
	 * deletion that skips it (the lead's decision 88, as the platform built it): a file trashed and then removed for
	 * good runs it once.
	 */
	public const KIND_EVENTS = array(
		'updated'     => array( 'file.updated' ),
		'renamed'     => array( 'file.renamed' ),
		'moved'       => array( 'file.moved' ),
		'deleted'     => array( 'file.trashed', 'file.deleted' ),
		'restored'    => array( 'file.restored' ),
		'unavailable' => array( 'file.access_lost' ),
		'created'     => array( 'file.created' ),
		'added'       => array( 'file.added' ),
	);

	/**
	 * The triggers only a folder has: their field is a folder.
	 */
	public const FOLDER_KINDS = array( 'created', 'added' );

	/**
	 * The field of a trigger about a file or folder, and of a trigger about a folder's files.
	 */
	public const FILE_META   = 'FILE';
	public const FOLDER_META = 'FOLDER';

	/**
	 * A Drive id as the platform takes it.
	 */
	private const DRIVE_ID = '/\A[A-Za-z0-9_-]{1,255}\z/';

	/**
	 * @var object The app's helpers (Google_App_Helpers and Google_File_Trigger_Helpers).
	 */
	private $helpers;

	/**
	 * @var callable( string ): array
	 */
	private $recipes;

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * @param object        $helpers The app's helpers.
	 * @param callable|null $recipes Returns the live recipes holding a trigger code.
	 * @param callable|null $log     Receives one line for each trigger or target left out.
	 */
	public function __construct( $helpers, $recipes = null, $log = null ) {
		$this->helpers = $helpers;
		$this->recipes = $recipes ?? static function ( $code ) {
			return Automator()->get->recipes_from_trigger_code( $code );
		};
		$this->log     = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_File_Trigger_Targets', true );
		};
	}

	/**
	 * What a platform event type runs, '' for one no trigger takes.
	 *
	 * @param mixed $event_type The event's type.
	 *
	 * @return string
	 */
	public static function kind_of_event( $event_type ) {
		foreach ( self::KIND_EVENTS as $kind => $events ) {
			if ( in_array( $event_type, $events, true ) ) {
				return $kind;
			}
		}

		return '';
	}

	/**
	 * The field of a trigger about `$kind`.
	 *
	 * @param string $kind What the trigger is about.
	 *
	 * @return string
	 */
	public static function meta_of_kind( $kind ) {
		return in_array( $kind, self::FOLDER_KINDS, true ) ? self::FOLDER_META : self::FILE_META;
	}

	/**
	 * The complete target list from the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build( $this->live() );
	}

	/**
	 * Each file and folder of the live recipes, for the settings page.
	 *
	 * @return array<string, array{name: string, kind: string, item: string, recipes: int[], unlisted: bool, over_limit: bool}>
	 */
	public function collect_watched() {
		return $this->watched( $this->live() );
	}

	/**
	 * The target list for recipes as recipes_from_trigger_code() returns them, by trigger code. Sorted by
	 * client_target_key, so the same triggers give the same list in any order. What it leaves out is logged.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $recipes_by_code );

		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each file and folder the same recipes hold, by client_target_key, as the settings page lists them: its name
	 * (the list's, else the one the builder saved, else its id), whether it is a file or a folder ('' when no list
	 * holds it), whether no list holds it, and whether the list leaves it out because the set already holds as many
	 * events as the platform takes. Each also holds `item`, its Drive id, and `recipes`, the ids of the live recipes
	 * with a trigger on it. Nothing is logged: build() logs what it leaves out.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array{name: string, kind: string, item: string, recipes: int[], unlisted: bool, over_limit: bool}>
	 */
	public function watched( array $recipes_by_code ) {
		$set  = $this->complete_set( $recipes_by_code );
		$over = array_flip( $set['over_limit'] );

		$watched = array();
		foreach ( $set['groups'] as $key => $group ) {
			$watched[ $key ] = array(
				'name'       => $group['name'],
				'kind'       => $group['kind'],
				'item'       => $group['file_id'],
				'recipes'    => $group['recipes'],
				'unlisted'   => '' === $group['kind'],
				'over_limit' => isset( $over[ $key ] ),
			);
		}
		ksort( $watched, SORT_STRING );

		return $watched;
	}

	/**
	 * The live recipes of each of the app's file trigger codes.
	 *
	 * @return array
	 */
	private function live() {
		$recipes = array();
		foreach ( array_keys( $this->helpers->google_trigger_codes() ) as $code ) {
			$recipes[ $code ] = (array) ( $this->recipes )( $code );
		}

		return $recipes;
	}

	/**
	 * The groups the live triggers make, the targets within the platform's bounds, the keys past the per-site
	 * limit, and one line for each trigger or target left out.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array{groups: array, targets: array, over_limit: string[], left_out: string[]}
	 */
	private function complete_set( array $recipes_by_code ) {
		$listed   = $this->helpers->google_trigger_listed();
		$groups   = array();
		$left_out = array();

		foreach ( $this->helpers->google_trigger_codes() as $code => $kind ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $groups, $left_out, $trigger, $kind, $listed, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}
		ksort( $groups, SORT_STRING );
		foreach ( $groups as $key => $group ) {
			$ids = array_values( $group['recipes'] );
			sort( $ids, SORT_NUMERIC );
			$groups[ $key ]['recipes'] = $ids;
		}

		$targets = array();
		foreach ( $groups as $key => $group ) {
			if ( '' !== $group['kind'] ) {
				$targets[] = $this->target( $key, $group );
			}
		}

		$set             = ( new Trigger_Target_Limits( (string) $this->helpers->get_platform_slug() ) )->keep( $targets, 'Google file' );
		$set['groups']   = $groups;
		$set['left_out'] = array_merge( $left_out, $set['left_out'] );

		return $set;
	}

	/**
	 * Add one trigger's file or folder, with its events, to its group. A trigger with no value, or with a value that
	 * is not a Drive id, is left out; a folder trigger whose value is a listed file is left out too.
	 *
	 * @param array  $groups   Groups by client_target_key.
	 * @param array  $left_out Lines for the log.
	 * @param mixed  $trigger  One live trigger.
	 * @param string $kind     What the trigger is about.
	 * @param array  $listed   The account's files and folders, by id.
	 * @param int    $recipe   The trigger's recipe's id.
	 *
	 * @return void
	 */
	private function add( array &$groups, array &$left_out, $trigger, $kind, array $listed, $recipe = 0 ) {
		$meta  = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();
		$code  = self::meta_of_kind( $kind );
		$value = $this->helpers::google_trigger_value( $meta, $code );
		$id    = isset( $trigger['ID'] ) && is_numeric( $trigger['ID'] ) ? (int) $trigger['ID'] : 0;

		if ( 1 !== preg_match( self::DRIVE_ID, $value ) ) {
			$left_out[] = sprintf( 'Google file trigger %d left out: its %s holds no Drive id.', $id, $code );
			return;
		}

		$target_kind = isset( $listed[ $value ] ) ? $listed[ $value ]['kind'] : '';

		if ( self::FOLDER_META === $code && 'file' === $target_kind ) {
			$left_out[] = sprintf( 'Google file trigger %d left out: its folder %s is a file.', $id, $value );
			return;
		}

		if ( '' === $target_kind ) {
			$left_out[] = sprintf( 'Google file trigger %d left out: no list of the account holds %s.', $id, $value );
		}

		$key = $this->client_target_key( $target_kind, $value );
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array(
				'kind'    => $target_kind,
				'file_id' => $value,
				'name'    => '' !== $target_kind ? $listed[ $value ]['name'] : $this->saved_name( $meta, $code, $value ),
				'events'  => array(),
				'recipes' => array(),
			);
		}

		if ( 0 < $recipe ) {
			$groups[ $key ]['recipes'][ $recipe ] = $recipe;
		}

		foreach ( self::KIND_EVENTS[ $kind ] as $event ) {
			$groups[ $key ]['events'][ $event ] = $event;
		}
	}

	/**
	 * The name the builder saved with a value, else the value.
	 *
	 * @param array  $meta  The trigger's meta.
	 * @param string $code  The field's option code.
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function saved_name( array $meta, $code, $value ) {
		$name = isset( $meta[ $code . '_readable' ] ) && is_string( $meta[ $code . '_readable' ] ) ? sanitize_text_field( $meta[ $code . '_readable' ] ) : '';

		return '' !== $name ? $name : $value;
	}

	/**
	 * One group as the platform's target.
	 *
	 * @param string $key   Its client_target_key.
	 * @param array  $group One file or folder, with the union of its triggers' events.
	 *
	 * @return array
	 */
	private function target( $key, array $group ) {
		$events = array_values( $group['events'] );
		sort( $events, SORT_STRING );

		return array(
			'client_target_key' => $key,
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'kind'           => $group['kind'],
				'file_id'        => $group['file_id'],
			),
		);
	}

	/**
	 * A target's key: `gf1-` and 40 hex characters of a hash of its kind and id. A value no list holds is keyed with
	 * no kind, so it never takes a listed target's key.
	 *
	 * @param string $kind    'file', 'folder' or ''.
	 * @param string $file_id The Drive id.
	 *
	 * @return string
	 */
	private function client_target_key( $kind, $file_id ) {
		return 'gf1-' . substr( hash( 'sha256', (string) wp_json_encode( array( $kind, $file_id ) ) ), 0, 40 );
	}
}
