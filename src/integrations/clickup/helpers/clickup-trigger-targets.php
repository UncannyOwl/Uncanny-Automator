<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The targets ClickUp's live triggers need: one per ClickUp Workspace they
 * name, `{schema_version: 1, team_id}`, with the event types its recipes need
 * (Automator-Platform `app/Integrations/ClickUp/README.md`, "The triggers").
 * The List, status, priority, tag and field a recipe picks are never sent: the
 * platform watches the whole Workspace and each trigger filters the event.
 *
 * The platform refuses the whole set when one Workspace is one the token
 * doesn't reach, so a Workspace the kept list ({@see ClickUp_Workspaces})
 * doesn't hold is left out and shown on the settings page.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Trigger_Targets {

	/** Each trigger, and the event type it needs. */
	const EVENTS = array(
		'CLICKUP_TASK_CREATED'               => 'task.created',
		'CLICKUP_TASK_RENAMED'               => 'task.renamed',
		'CLICKUP_TASK_STATUS_CHANGED'        => 'task.status_changed',
		'CLICKUP_TASK_CLOSED'                => 'task.status_changed',
		'CLICKUP_TASK_ASSIGNEE_CHANGED'      => 'task.assignees_changed',
		'CLICKUP_TASK_DUE_DATE_CHANGED'      => 'task.due_date_changed',
		'CLICKUP_TASK_PRIORITY_CHANGED'      => 'task.priority_changed',
		'CLICKUP_TASK_TAG_CHANGED'           => 'task.tags_changed',
		'CLICKUP_TASK_DESCRIPTION_CHANGED'   => 'task.description_changed',
		'CLICKUP_TASK_CUSTOM_FIELD_CHANGED'  => 'task.custom_field_changed',
		'CLICKUP_TASK_MOVED'                 => 'task.moved',
		'CLICKUP_TASK_COMMENT_POSTED'        => 'task.comment_posted',
		'CLICKUP_TASK_COMMENT_UPDATED'       => 'task.comment_updated',
		'CLICKUP_TASK_DELETED'               => 'task.deleted',
		'CLICKUP_TASK_TIME_TRACKED'          => 'task.time_tracked',
		'CLICKUP_TASK_TIME_ESTIMATE_CHANGED' => 'task.time_estimate_changed',
		'CLICKUP_LIST_CREATED'               => 'list.created',
		'CLICKUP_FOLDER_CREATED'             => 'folder.created',
		'CLICKUP_SPACE_CREATED'              => 'space.created',
	);

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The Workspaces the token reaches, by id, or null when unknown.
	 *
	 * @var callable
	 */
	private $reachable;

	/**
	 * @param callable|null $log       Logs a line; automator_log() by default.
	 * @param callable|null $reachable The Workspaces the token reaches; the helpers' kept list by default.
	 */
	public function __construct( ?callable $log = null, ?callable $reachable = null ) {
		$this->log       = $log ?? static function ( $message ) {
			automator_log( $message, 'ClickUp_Trigger_Targets', true );
		};
		$this->reachable = $reachable ?? static function () {
			return ( new ClickUp_App_Helpers( ClickUp_Integration::get_config() ) )->reachable_workspaces();
		};
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * The targets of these recipes, each Workspace once, in key order.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array[]
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $this->groups( $recipes_by_code ) );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each Workspace the live recipes name, for the settings page.
	 *
	 * @return array<string, array>
	 */
	public function collect_workspaces() {
		return $this->workspaces( $this->live_recipes() );
	}

	/**
	 * Each Workspace these recipes name, by target key: its name, id and recipes, and whether it was left out over
	 * the limit, refused, or isn't one the token reaches.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array<string, array>
	 */
	public function workspaces( array $recipes_by_code ) {
		$groups     = $this->groups( $recipes_by_code );
		$set        = $this->complete_set( $groups );
		$over_limit = array_flip( $set['over_limit'] );
		$refused    = array_flip( $set['refused'] );

		$workspaces = array();
		foreach ( $groups as $group ) {
			$key                = self::client_target_key( $group['team'] );
			$workspaces[ $key ] = array(
				'name'          => $group['name'],
				'team'          => $group['team'],
				'recipes'       => $group['recipes'],
				'over_limit'    => isset( $over_limit[ $key ] ),
				'refused'       => isset( $refused[ $key ] ),
				'not_reachable' => ! isset( $refused[ $key ] ) && $group['not_reachable'],
			);
		}
		ksort( $workspaces, SORT_STRING );

		return $workspaces;
	}

	/**
	 * A Workspace's target key: `clickup1-` and 40 hex of its id's SHA-256.
	 *
	 * @param string $team The Workspace's id.
	 *
	 * @return string
	 */
	public static function client_target_key( $team ) {
		return 'clickup1-' . substr( hash( 'sha256', (string) $team ), 0, 40 );
	}

	/**
	 * The live recipes of each ClickUp trigger.
	 *
	 * @return array<string, array[]>
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( array_keys( self::EVENTS ) as $code ) {
			$recipes[ $code ] = Automator()->get->recipes_from_trigger_code( $code );
		}

		return $recipes;
	}

	/**
	 * The targets the platform would take, and why each other was left out.
	 *
	 * @param array<string, array> $groups The Workspaces.
	 *
	 * @return array{targets: array[], over_limit: string[], refused: string[], left_out: string[]}
	 */
	private function complete_set( array $groups ) {
		$targets  = array();
		$refused  = array();
		$left_out = array();

		foreach ( $groups as $group ) {
			$target = $this->target( $group );
			try {
				Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
			} catch ( \InvalidArgumentException $refusal ) {
				$refused[]  = $target['client_target_key'];
				$left_out[] = sprintf( 'ClickUp target %s left out: %s', $target['client_target_key'], $refusal->getMessage() );
				continue;
			}
			if ( $group['not_reachable'] ) {
				$left_out[] = sprintf( "ClickUp target %s left out: the Workspace isn't one the connected ClickUp login reaches.", $target['client_target_key'] );
				continue;
			}
			$targets[ $target['client_target_key'] ] = $target;
		}
		ksort( $targets, SORT_STRING );

		$set = ( new Trigger_Target_Limits( 'clickup' ) )->keep( array_values( $targets ), 'ClickUp' );

		return array(
			'targets'    => $set['targets'],
			'over_limit' => $set['over_limit'],
			'refused'    => $refused,
			'left_out'   => array_merge( $left_out, $set['left_out'] ),
		);
	}

	/**
	 * The recipes' triggers, by the Workspace they name.
	 *
	 * @param array<string, array[]> $recipes_by_code Recipes, by trigger code.
	 *
	 * @return array<string, array>
	 */
	private function groups( array $recipes_by_code ) {
		$groups    = array();
		$reachable = ( $this->reachable )();
		// A kept list naming none proves nothing about reach: unknown, so every Workspace a trigger names is watched.
		$reachable = array() === $reachable ? null : $reachable;

		foreach ( self::EVENTS as $code => $event ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$this->add( $groups, $trigger, $event, $reachable, absint( $recipe['ID'] ?? 0 ) );
				}
			}
		}

		foreach ( $groups as $team => $group ) {
			$ids = array_values( $group['recipes'] );
			sort( $ids, SORT_NUMERIC );
			$groups[ $team ]['recipes'] = $ids;
		}

		return $groups;
	}

	/**
	 * Add one trigger's Workspace and event.
	 *
	 * @param array                    $groups    The Workspaces so far.
	 * @param mixed                    $trigger   The trigger.
	 * @param string                   $event     Its event type.
	 * @param array<string, true>|null $reachable The Workspaces the token reaches, or null when unknown.
	 * @param int                      $recipe    The recipe.
	 *
	 * @return void
	 */
	private function add( array &$groups, $trigger, $event, $reachable, $recipe ) {
		$meta = is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$team = is_scalar( $meta['TEAM'] ?? null ) ? trim( (string) $meta['TEAM'] ) : '';
		if ( '' === $team ) {
			return;
		}

		if ( ! isset( $groups[ $team ] ) ) {
			$groups[ $team ] = array(
				'team'          => $team,
				'name'          => $team,
				'not_reachable' => null !== $reachable && ! isset( $reachable[ $team ] ),
				'events'        => array(),
				'recipes'       => array(),
			);
		}
		if ( 0 < $recipe ) {
			$groups[ $team ]['recipes'][ $recipe ] = $recipe;
		}
		if ( is_string( $meta['TEAM_readable'] ?? null ) && '' !== $meta['TEAM_readable'] ) {
			$groups[ $team ]['name'] = $meta['TEAM_readable'];
		}
		$groups[ $team ]['events'][ $event ] = $event;
	}

	/**
	 * One Workspace's target.
	 *
	 * @param array $group The Workspace.
	 *
	 * @return array
	 */
	private function target( array $group ) {
		$events = array_values( $group['events'] );
		sort( $events, SORT_STRING );

		return array(
			'client_target_key' => self::client_target_key( $group['team'] ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'team_id'        => $group['team'],
			),
		);
	}
}
