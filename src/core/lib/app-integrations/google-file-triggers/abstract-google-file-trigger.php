<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_File_Trigger
 *
 * What every file trigger of a Google file app (Drive, Docs, Slides) does once the platform delivered its event
 * (the app's Google_File_Event_Fanout): offer the field for what it watches, keep only its own target's events, fill
 * the file's tokens, and charge a redelivered event once. Each trigger names its code, hook and sentence, and states
 * the "Enable triggers" step in its setup_trigger(); what it is about comes from its code (Google_File_Trigger_Helpers::google_trigger_codes()),
 * so the field, the events and the tokens follow from that one place.
 *
 * Anonymous: Google sends no person, and the platform's event names none.
 *
 * @property object $helpers The app's helpers (Google_App_Helpers and Google_File_Trigger_Helpers).
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Google_File_Trigger extends App_Trigger {

	/**
	 * A trigger about a folder's files takes a folder; every other takes a picked file or a folder.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->is_folder_trigger()
				? $this->helpers->get_google_trigger_folder_field( $this->get_trigger_meta() )
				: $this->helpers->get_google_trigger_file_field( $this->get_trigger_meta(), $this->kind() ),
		);
	}

	/**
	 * The file's tokens, with the previous name or folder for a rename or a move, and the watched folder for a
	 * trigger watching a folder.
	 *
	 * @param array $trigger Trigger data.
	 * @param array $tokens  Existing tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$watched_folder = $this->is_folder_trigger()
			|| 'folder' === $this->helpers->google_trigger_kind( $this->helpers::google_trigger_value( $trigger['meta'] ?? array(), $this->get_trigger_meta() ) );

		return array_merge( Google_File_Trigger_Tokens::define( $this->kind(), $watched_folder, $this->helpers->google_trigger_words() ), $tokens );
	}

	/**
	 * An event of this trigger's own target, delivered on the connection the app's triggers watch.
	 *
	 * @param array $trigger   Trigger data.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		return $this->helpers->google_event_matches( $trigger['meta'] ?? array(), $this->get_trigger_meta(), $hook_args[0] ?? null )
			&& $this->helpers->delivered_on_trigger_connection( $hook_args[2] ?? null );
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $completed_trigger Completed trigger data.
	 * @param array $hook_args         ( $event, $event_id, $connection_id ).
	 *
	 * @return array
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		return $this->with_field_tokens( $completed_trigger, Google_File_Trigger_Tokens::hydrate( $hook_args[0] ?? null, $this->helpers ) );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger that is completing.
	 * @param array $hook_args ( $event, $event_id, $connection_id ).
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return $this->helpers->google_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}

	/**
	 * What this trigger is about.
	 *
	 * @return string
	 */
	protected function kind() {
		return $this->helpers->google_trigger_kind_of_code( $this->get_trigger_code() );
	}

	/**
	 * Whether this trigger is about a folder's files.
	 *
	 * @return bool
	 */
	private function is_folder_trigger() {
		return in_array( $this->kind(), Google_File_Trigger_Targets::FOLDER_KINDS, true );
	}
}
