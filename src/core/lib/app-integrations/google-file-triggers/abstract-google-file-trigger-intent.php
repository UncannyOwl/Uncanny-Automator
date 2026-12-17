<?php

namespace Uncanny_Automator\App_Integrations;

/**
 * Class Google_File_Trigger_Intent
 *
 * Keeps the platform's list of a Google file app's watched files and folders (Drive, Docs, Slides) equal to the
 * app's live file triggers while Enable triggers is on, and empty while it is off ({@see Configured_Target_Trigger_Intent}),
 * on the app's default `/v3` connection; a disconnect ends that connection, and the platform its targets.
 *
 * What the three share beyond any app with configured targets: the switch option and the words come from the app's
 * helpers ({@see Google_File_Trigger_Helpers}), and the targets from Google_File_Trigger_Targets. Each app's subclass
 * names its helpers and the literal names of its cron hook, options and transients.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class Google_File_Trigger_Intent extends Configured_Target_Trigger_Intent {

	/**
	 * The app's platform slug.
	 *
	 * @return string
	 */
	protected function slug() {
		return (string) $this->helpers()->get_platform_slug();
	}

	/**
	 * @return string
	 */
	protected function switch_option() {
		return $this->helpers()->google_triggers_switch_option();
	}

	/**
	 * The live file triggers' files and folders.
	 *
	 * @return array
	 */
	public function collect_targets() {
		return ( new Google_File_Trigger_Targets( $this->helpers() ) )->collect();
	}

	/**
	 * @param string $outcome    The sync's outcome.
	 * @param string $error_type The platform's error type.
	 *
	 * @return string
	 */
	protected function refusal( $outcome, $error_type ) {
		return $this->helpers()->google_trigger_words()->sync_refusal( $outcome, $error_type );
	}

	/**
	 * @return string
	 */
	protected function no_connection_refusal() {
		return $this->helpers()->google_trigger_words()->not_connected();
	}
}
