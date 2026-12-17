<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * The ClickUp Workspaces the site's platform connection reaches, as the
 * platform last listed them (`list-workspaces` on `/v3`). The platform refuses
 * a whole set of trigger targets when one names a Workspace the token does not
 * reach, so the triggers watch only these ({@see ClickUp_Trigger_Targets}).
 *
 * The record is stored under the `automator_clickup_` prefix, so Disconnect
 * deletes it with the rest of the login's options. A record of another
 * connection is replaced. Holds no network: the caller reports each read.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Workspaces {

	/** The record. Under the `automator_clickup_` prefix: Disconnect deletes those options. */
	const OPTION = 'automator_clickup_workspaces';

	/**
	 * A Workspace list the platform connection answered. An answer that lists no Workspace changes nothing: only a
	 * list that names a Workspace may change what the triggers watch, because an empty one would leave out every
	 * Workspace they name.
	 *
	 * @param string $connection_id The connection.
	 * @param array  $teams         ClickUp's `teams`, each with its `id`.
	 *
	 * @return bool Whether the Workspaces the triggers may watch changed.
	 */
	public function observe_list( $connection_id, array $teams ) {
		$ids = array();

		foreach ( $teams as $team ) {
			$id = is_array( $team ) && is_scalar( $team['id'] ?? null ) ? (string) $team['id'] : '';
			if ( 1 === preg_match( ClickUp_Target_Shape::TEAM_PATTERN, $id ) ) {
				$ids[ $id ] = $id;
			}
		}

		if ( array() === $ids ) {
			return false;
		}

		$ids = array_values( $ids );
		sort( $ids, SORT_STRING );
		$before = $this->reachable( $connection_id );

		automator_update_option(
			self::OPTION,
			array(
				'connection' => (string) $connection_id,
				'ids'        => $ids,
			),
			false
		);

		return $before !== $ids;
	}

	/**
	 * The Workspaces the platform last listed for the connection, or null while the site holds no list for it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return string[]|null
	 */
	public function reachable( $connection_id ) {
		$stored = automator_get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) || ( $stored['connection'] ?? null ) !== (string) $connection_id || ! is_array( $stored['ids'] ?? null ) ) {
			return null;
		}

		return array_values( array_filter( $stored['ids'], 'is_string' ) );
	}
}
