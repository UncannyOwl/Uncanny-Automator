<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Exception;

/**
 * The reads ClickUp's triggers make on `/v3` (Automator-Platform
 * `app/Integrations/ClickUp/README.md`, "The pickers"): a Folder's Lists, for
 * a trigger left on "Any list", and a Workspace's Spaces, to name the Space an
 * event carried under "Any space"; a List's statuses and custom fields and a
 * Space's tags, for the trigger's pickers. Each throws when the read fails, so
 * a caller never takes a failed read for an empty one.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
trait ClickUp_Trigger_Reads {

	/**
	 * A Folder's Lists (`list-lists`; `<space_id>|SPACE_ID` is the Space's Lists outside any Folder), each List's name
	 * by its id (the id when ClickUp names none). Look a List up with isset(): a numeric id is an integer key.
	 *
	 * @param string $folder The Folder, as the Folder field saves it.
	 *
	 * @return array<string, string>
	 * @throws Exception When the read fails.
	 */
	public function read_folder_lists( $folder ) {
		$response = $this->request_on(
			true,
			array(
				'action'    => 'get_lists',
				'folder_id' => (string) $folder,
			)
		);

		return self::names_by_id( $response['data']['lists'] ?? array() );
	}

	/**
	 * A Workspace's Spaces (`list-spaces`), each Space's name by its id (the id when ClickUp names none). Look a Space
	 * up with isset(): a numeric id is an integer key.
	 *
	 * @param string $team The Workspace.
	 *
	 * @return array<string, string>
	 * @throws Exception When the read fails.
	 */
	public function read_team_spaces( $team ) {
		$response = $this->request_on(
			true,
			array(
				'action'  => 'get_spaces',
				'team_id' => (string) $team,
			)
		);

		return self::names_by_id( $response['data']['spaces'] ?? array() );
	}

	/**
	 * Each record's name by its id; a record with no id is left out, one with no name is named by its id.
	 *
	 * @param mixed $records The records ClickUp answered.
	 *
	 * @return array<string, string>
	 */
	private static function names_by_id( $records ) {
		$names = array();
		foreach ( (array) $records as $record ) {
			$id = is_array( $record ) && is_scalar( $record['id'] ?? null ) ? trim( (string) $record['id'] ) : '';
			if ( '' === $id ) {
				continue;
			}
			$name         = is_string( $record['name'] ?? null ) ? trim( $record['name'] ) : '';
			$names[ $id ] = '' !== $name ? $name : $id;
		}

		return $names;
	}

	/**
	 * A List's statuses (`list-statuses`), each `{status, type}`.
	 *
	 * @param string $list_id The List.
	 *
	 * @return array<int, array{status: string, type: string}>
	 * @throws Exception When the read fails.
	 */
	public function read_list_statuses( $list_id ) {
		$response = $this->request_on(
			true,
			array(
				'action'  => 'list-statuses',
				'list_id' => (string) $list_id,
			)
		);

		$statuses = array();
		foreach ( (array) ( $response['data']['statuses'] ?? array() ) as $status ) {
			$name = is_array( $status ) && is_string( $status['status'] ?? null ) ? trim( $status['status'] ) : '';
			if ( '' !== $name ) {
				$statuses[] = array(
					'status' => $name,
					'type'   => is_string( $status['type'] ?? null ) ? $status['type'] : '',
				);
			}
		}

		return $statuses;
	}

	/**
	 * A List's custom fields (`list-custom-fields`), each `{field_id, name, type}`.
	 *
	 * @param string $list_id The List.
	 *
	 * @return array<int, array{field_id: string, name: string, type: string}>
	 * @throws Exception When the read fails.
	 */
	public function read_list_custom_fields( $list_id ) {
		$response = $this->request_on(
			true,
			array(
				'action'  => 'list-custom-fields',
				'list_id' => (string) $list_id,
			)
		);

		$fields = array();
		foreach ( (array) ( $response['data']['custom_fields'] ?? array() ) as $field ) {
			$id = is_array( $field ) && is_scalar( $field['field_id'] ?? null ) ? (string) $field['field_id'] : '';
			if ( '' !== $id ) {
				$fields[] = array(
					'field_id' => $id,
					'name'     => is_string( $field['name'] ?? null ) ? $field['name'] : $id,
					'type'     => is_string( $field['type'] ?? null ) ? $field['type'] : '',
				);
			}
		}

		return $fields;
	}

	/**
	 * A Space's tags (`list-space-tags`), by name.
	 *
	 * @param string $space The Space.
	 *
	 * @return string[]
	 * @throws Exception When the read fails.
	 */
	public function read_space_tags( $space ) {
		$response = $this->request_on(
			true,
			array(
				'action'   => 'list-space-tags',
				'space_id' => (string) $space,
			)
		);

		$tags = array();
		foreach ( (array) ( $response['data']['tags'] ?? array() ) as $tag ) {
			$name = is_array( $tag ) && is_string( $tag['name'] ?? null ) ? trim( $tag['name'] ) : '';
			if ( '' !== $name && ! isset( $tags[ strtolower( $name ) ] ) ) {
				$tags[ strtolower( $name ) ] = $name;
			}
		}

		return array_values( $tags );
	}
}
