<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;

/**
 * The audiences this site asks the platform to watch (the contract's section
 * 3): one target per audience, `{schema_version: 1, list_id}`, naming the
 * events its live triggers read, in byte order.
 *
 * A trigger that picks an audience asks for that audience. "Any audience", and
 * the released "A contact email is changed", which picks none, ask for the
 * audiences {@see Mailchimp_Audiences::any()} names: those holding this site's
 * hand-pasted webhook, or every audience when none does and none is unknown.
 * "Any audience" means the audiences known at the last list read; one made in
 * Mailchimp later joins at the next.
 *
 * An audience the account's last list does not hold is left out: the platform
 * refuses a target on it, and would refuse the whole list with it. While no
 * list was read on the connection, every audience is left out and the
 * hand-pasted route keeps running the released triggers.
 *
 * The targets are kept within the platform's listed limits
 * ({@see Trigger_Target_Limits}): audiences a trigger picks first, then the
 * ones only "Any audience" asks for, each group in key order, so a build keeps
 * the same audiences every time. The rest are over the limit.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Mailchimp_Trigger_Targets {

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * Returns the live recipes of a trigger code.
	 *
	 * @var callable( string ): array
	 */
	private $recipes_of;

	/**
	 * Returns the id of the connection the targets go on, '' when none.
	 *
	 * @var callable(): string
	 */
	private $connection_id;

	/**
	 * Reads the account's audiences, which records them ({@see Mailchimp_Audiences::record()}).
	 *
	 * @var callable(): void
	 */
	private $read_audiences;

	/**
	 * @var Trigger_Target_Limits
	 */
	private $limits;

	/**
	 * @param callable|null              $log            Logs a line; automator_log() by default.
	 * @param callable|null              $recipes_of     Returns the live recipes of a trigger code.
	 * @param callable|null              $connection_id  Returns the connection's id, '' when none.
	 * @param callable|null              $read_audiences Reads the account's audiences on `/v3`.
	 * @param Trigger_Target_Limits|null $limits         The platform's listed limits.
	 */
	public function __construct( $log = null, $recipes_of = null, $connection_id = null, $read_audiences = null, $limits = null ) {
		$this->log            = $log ?? static function ( $message ) {
			automator_log( $message, 'Mailchimp_Trigger_Targets', true );
		};
		$this->recipes_of     = $recipes_of ?? static function ( $code ) {
			return Automator()->get->recipes_from_trigger_code( $code );
		};
		$this->connection_id  = $connection_id ?? static function () {
			$connection = ( new Mailchimp_App_Helpers( Mailchimp_Integration::get_config() ) )->route()->connection();

			return null === $connection ? '' : $connection->connection_id();
		};
		$this->read_audiences = $read_audiences ?? static function () {
			( new Mailchimp_App_Helpers( Mailchimp_Integration::get_config() ) )->read_audiences();
		};
		$this->limits         = $limits ?? new Trigger_Target_Limits( 'mailchimp' );
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		$set = $this->set( $this->live_recipes() );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each audience the live recipes ask for, by target key, for the settings page.
	 *
	 * @return array<string, array{list_id: string, name: string, events: string[], recipes: int[], over_limit: bool, unlisted: bool}>
	 */
	public function collect_audiences() {
		return $this->set( $this->live_recipes() )['audiences'];
	}

	/**
	 * The set these recipes make.
	 *
	 * @param array<string, array[]> $recipes_by_code Live recipes, by trigger code.
	 *
	 * @return array{targets: array[], audiences: array<string, array>, left_out: string[]}
	 */
	public function set( array $recipes_by_code ) {
		$connection_id = (string) ( $this->connection_id )();
		$asks          = $this->asks( $recipes_by_code );
		if ( array() === $asks['picked'] && array() === $asks['any'] ) {
			return array(
				'targets'   => array(),
				'audiences' => array(),
				'left_out'  => array(),
			);
		}

		$kept = '' === $connection_id ? null : $this->kept_list( $connection_id );
		$any  = '' === $connection_id ? array() : Mailchimp_Audiences::any( $connection_id );

		$events  = $asks['picked'];
		$recipes = $asks['recipes'];
		foreach ( $any as $list_id ) {
			foreach ( $asks['any'] as $event => $recipe_ids ) {
				$events[ $list_id ][ $event ] = $event;
				foreach ( $recipe_ids as $recipe_id ) {
					$recipes[ $list_id ][ $recipe_id ] = $recipe_id;
				}
			}
		}

		$left_out  = array();
		$audiences = array();
		$groups    = array(
			0 => array(),
			1 => array(),
		);
		foreach ( $events as $list_id => $types ) {
			$list_id = (string) $list_id;
			$key     = self::client_target_key( $list_id );
			$types   = array_values( $types );
			sort( $types, SORT_STRING );
			$listed = null !== $kept && isset( $kept['audiences'][ $list_id ] );

			$audiences[ $key ] = array(
				'list_id'    => $list_id,
				'name'       => $listed ? (string) $kept['audiences'][ $list_id ] : $list_id,
				'events'     => $types,
				'recipes'    => self::sorted_ids( $recipes[ $list_id ] ?? array() ),
				'over_limit' => false,
				'unlisted'   => ! $listed,
			);

			if ( ! $listed ) {
				$left_out[] = sprintf( 'Mailchimp target for audience %s left out: the account\'s last audience list does not hold it.', $list_id );
				continue;
			}

			$groups[ isset( $asks['picked'][ $list_id ] ) ? 0 : 1 ][ $key ] = array(
				'client_target_key' => $key,
				'configuration'     => array(
					'schema_version' => 1,
					'list_id'        => $list_id,
				),
				'event_types'       => $types,
			);
		}
		ksort( $groups[0], SORT_STRING );
		ksort( $groups[1], SORT_STRING );
		ksort( $audiences, SORT_STRING );

		$limited = $this->limits->keep( array_merge( array_values( $groups[0] ), array_values( $groups[1] ) ), 'Mailchimp' );
		foreach ( $limited['over_limit'] as $key ) {
			$audiences[ $key ]['over_limit'] = true;
		}

		return array(
			'targets'   => $limited['targets'],
			'audiences' => $audiences,
			'left_out'  => array_merge( $left_out, $limited['left_out'] ),
		);
	}

	/**
	 * An audience's target key: `mailchimp1-` and 40 hex of its id's SHA-256.
	 *
	 * @param string $list_id The audience.
	 *
	 * @return string
	 */
	public static function client_target_key( $list_id ) {
		return 'mailchimp1-' . substr( hash( 'sha256', (string) $list_id ), 0, 40 );
	}

	/**
	 * The live recipes of each Mailchimp trigger, by its code.
	 *
	 * @return array<string, array[]>
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( Mailchimp_Trigger_Events::triggers() as $code ) {
			$recipes[ $code ] = array_values( (array) ( $this->recipes_of )( $code ) );
		}

		return $recipes;
	}

	/**
	 * What the live triggers ask for: the events on each audience a trigger picks, and the events "Any audience" asks
	 * for, each with its recipes.
	 *
	 * @param array<string, array[]> $recipes_by_code Live recipes, by trigger code.
	 *
	 * @return array{picked: array<string, array<string, string>>, any: array<string, int[]>, recipes: array<string, int[]>}
	 */
	private function asks( array $recipes_by_code ) {
		$picked  = array();
		$any     = array();
		$recipes = array();
		foreach ( Mailchimp_Trigger_Events::triggers() as $event => $code ) {
			$field = Mailchimp_Trigger_Events::audience_field( $code );
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				$recipe_id = absint( $recipe['ID'] ?? 0 );
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$list_id = self::audience_of( $trigger, $field );
					if ( null === $list_id ) {
						continue;
					}
					if ( '-1' === $list_id ) {
						$any[ $event ][ $recipe_id ] = $recipe_id;
						continue;
					}
					$picked[ $list_id ][ $event ]      = $event;
					$recipes[ $list_id ][ $recipe_id ] = $recipe_id;
				}
			}
		}

		return array(
			'picked'  => $picked,
			'any'     => $any,
			'recipes' => $recipes,
		);
	}

	/**
	 * A trigger's audience: '-1' for "Any audience" or a trigger that picks none, an audience id, or null for a
	 * trigger whose field holds neither.
	 *
	 * @param mixed  $trigger The trigger, with its meta.
	 * @param string $field   Its audience field, '' when it has none.
	 *
	 * @return string|null
	 */
	private static function audience_of( $trigger, $field ) {
		if ( '' === $field ) {
			return '-1';
		}

		$meta  = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$value = is_scalar( $meta[ $field ] ?? null ) ? trim( (string) $meta[ $field ] ) : '';

		return '-1' === $value || 1 === preg_match( Mailchimp_Target_Shape::LIST_ID_PATTERN, $value ) ? $value : null;
	}

	/**
	 * The account's last audience list on the connection, read once when none was read on it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return array|null
	 */
	private function kept_list( $connection_id ) {
		$kept = Mailchimp_Audiences::kept( $connection_id );
		if ( null !== $kept ) {
			return $kept;
		}

		try {
			( $this->read_audiences )();
		} catch ( \Throwable $error ) {
			( $this->log )( 'Mailchimp audiences could not be read: ' . $error->getMessage() );
		}

		return Mailchimp_Audiences::kept( $connection_id );
	}

	/**
	 * @param int[] $ids Ids by id.
	 *
	 * @return int[]
	 */
	private static function sorted_ids( array $ids ) {
		$ids = array_values( array_filter( $ids ) );
		sort( $ids, SORT_NUMERIC );

		return $ids;
	}
}
