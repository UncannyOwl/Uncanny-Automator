<?php
/**
 * Create a meeting with Google Meet
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;
use Uncanny_Automator\Recipe\Log_Properties;

/**
 * Class Google_Meet_Create_Meeting
 *
 * Makes a new meeting in the connected Google account, with the account's
 * default settings. A meeting made through Google's API has no title, time or
 * guests (those belong to a Calendar event), so the step has no fields; its
 * tokens are the meeting's ID, link and code. The ID is what a later step
 * ends the meeting or reads its attendees by.
 *
 * @property Google_Meet_App_Helpers $helpers
 * @property Google_Meet_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_Create_Meeting extends App_Action {

	use Log_Properties;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_MEET' );
		$this->set_action_code( 'GOOGLE_MEET_CREATE_MEETING' );
		$this->set_action_meta( 'MEETING' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		// No pill: the meeting is a room with a link, and Google takes no field for it.
		$this->set_sentence( esc_html_x( 'Create a meeting', 'Google Meet', 'uncanny-automator' ) );
		$this->set_readable_sentence( esc_html_x( 'Create a meeting', 'Google Meet', 'uncanny-automator' ) );
	}

	/**
	 * Define options: none. The route takes no field.
	 *
	 * @return array
	 */
	public function options() {
		return array();
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'MEETING_ID'   => array(
				'name' => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
			'MEETING_LINK' => array(
				'name' => esc_html_x( 'Meeting link', 'Google Meet', 'uncanny-automator' ),
				'type' => 'url',
			),
			'MEETING_CODE' => array(
				'name' => esc_html_x( 'Meeting code', 'Google Meet', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Create the meeting.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When the platform refuses the create.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$meeting = $this->api->create_meeting( $action_data );

		$tokens = array(
			'MEETING_ID'   => (string) ( $meeting['space_name'] ?? '' ),
			'MEETING_LINK' => (string) ( $meeting['meeting_uri'] ?? '' ),
			'MEETING_CODE' => (string) ( $meeting['meeting_code'] ?? '' ),
		);

		$this->hydrate_tokens( $tokens );
		$this->log_meeting( $tokens );

		return true;
	}

	/**
	 * Show the meeting in the run's log. The log shows a token's value only
	 * where a later step used it, and this step has no field, so without
	 * these properties its log row says nothing of the meeting it made.
	 *
	 * @param array<string, string> $tokens The meeting's ID, link and code.
	 *
	 * @return void
	 */
	private function log_meeting( array $tokens ) {
		$labels = array(
			'MEETING_ID'   => esc_html_x( 'Meeting ID', 'Google Meet', 'uncanny-automator' ),
			'MEETING_LINK' => esc_html_x( 'Meeting link', 'Google Meet', 'uncanny-automator' ),
			'MEETING_CODE' => esc_html_x( 'Meeting code', 'Google Meet', 'uncanny-automator' ),
		);

		$properties = array();

		foreach ( $labels as $token => $label ) {
			if ( '' === $tokens[ $token ] ) {
				continue;
			}

			$properties[] = array(
				'type'  => 'text',
				'label' => $label,
				'value' => $tokens[ $token ],
			);
		}

		if ( ! empty( $properties ) ) {
			$this->set_log_properties( ...$properties );
		}
	}
}
