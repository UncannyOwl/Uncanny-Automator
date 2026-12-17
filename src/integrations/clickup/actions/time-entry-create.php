<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Create {{a time entry}}.
 *
 * `log-time-entry`: a time entry in the picked team, from its start and duration. ClickUp takes a time entry on a
 * task, or for another user, only on a Business Plus or Enterprise Workspace.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Time_Entry_Create extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TIME_ENTRY_CREATE' );
		$this->set_action_meta( 'DESCRIPTION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Create {{a time entry}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Time entry description
				esc_html_x( 'Create {{a time entry:%1$s}}', 'ClickUp', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->get_team_option_config(),
			array(
				'option_code'           => 'START_DATE',
				'label'                 => esc_html_x( 'Start date', 'ClickUp', 'uncanny-automator' ),
				'input_type'            => 'date',
				'required'              => true,
				'supports_custom_value' => true,
				'supports_tokens'       => true,
			),
			array(
				'option_code'           => 'START_TIME',
				'label'                 => esc_html_x( 'Start time', 'ClickUp', 'uncanny-automator' ),
				'input_type'            => 'time',
				'required'              => false,
				'supports_custom_value' => true,
				'supports_tokens'       => true,
			),
			array(
				'option_code'     => 'DURATION',
				'label'           => esc_html_x( 'Duration (minutes)', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'int',
				'required'        => true,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'TASK',
				'label'           => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Optional. ClickUp takes a time entry on a task only on a Business Plus or Enterprise Workspace.', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Description', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code' => 'BILLABLE',
				'label'       => esc_html_x( 'Billable', 'ClickUp', 'uncanny-automator' ),
				'input_type'  => 'checkbox',
				'is_toggle'   => true,
			),
			array(
				'option_code'     => 'ASSIGNEE',
				'label'           => esc_html_x( 'For another user', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Optional: a ClickUp user ID (Business Plus or Enterprise Workspace).', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
			array(
				'option_code'     => 'TAGS',
				'label'           => esc_html_x( 'Tags', 'ClickUp', 'uncanny-automator' ),
				'description'     => esc_html_x( 'Optional: tag names, separated by commas.', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
			),
		);
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'TIME_ENTRY_ID' => array(
				'name' => esc_html_x( 'Time entry ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'TASK_ID'       => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'START'         => array(
				'name' => esc_html_x( 'Start', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'END'           => array(
				'name' => esc_html_x( 'End', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DURATION_MS'   => array(
				'name' => esc_html_x( 'Duration (milliseconds)', 'ClickUp', 'uncanny-automator' ),
				'type' => 'int',
			),
			'BILLABLE'      => array(
				'name' => esc_html_x( 'Billable', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DESCRIPTION'   => array(
				'name' => esc_html_x( 'Description', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'USER_ID'       => array(
				'name' => esc_html_x( 'User ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed action data.
	 *
	 * @return bool
	 * @throws \Exception When an input is refused or the platform refuses the call.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$start   = self::start_ms( $parsed );
		$minutes = self::required_text( $parsed, 'DURATION', esc_html_x( 'Duration (minutes)', 'ClickUp', 'uncanny-automator' ) );

		if ( ! is_numeric( $minutes ) || (float) $minutes <= 0 ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The duration must be a number of minutes greater than 0.', 'ClickUp', 'uncanny-automator' ) );
		}

		$body = array(
			'team_id'     => self::team_id( $parsed ),
			'start'       => (int) $start,
			'duration_ms' => (int) round( (float) $minutes * 60000 ),
			'billable'    => self::checked( $parsed, 'BILLABLE' ),
		);

		if ( '' !== self::optional_text( $parsed, 'TASK' ) ) {
			$body['task_id'] = self::task_id( $parsed, 'TASK', esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ) );
		}

		$description = trim( sanitize_textarea_field( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) ) );
		if ( '' !== $description ) {
			$body['description'] = $description;
		}

		$assignee = self::user_id( $parsed, 'ASSIGNEE', esc_html_x( 'For another user', 'ClickUp', 'uncanny-automator' ) );
		if ( null !== $assignee ) {
			$body['assignee'] = $assignee;
		}

		$tags = array_filter( array_map( 'trim', explode( ',', self::optional_text( $parsed, 'TAGS' ) ) ), 'strlen' );
		if ( array() !== $tags ) {
			$body['tags'] = array_map(
				static function ( $name ) {
					return array( 'name' => $name );
				},
				array_values( $tags )
			);
		}

		return $this->write_v3( 'log-time-entry', $body, $parsed, $action_data );
	}

	/**
	 * Fill the tokens from the route's answer, from the call or the platform's completed job.
	 *
	 * @param array $response    The answer.
	 * @param array $parsed      The parsed fields.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = self::answer( $response );

		$this->hydrate_tokens(
			array(
				'TIME_ENTRY_ID' => self::value_text( $data['time_entry_id'] ?? '' ),
				'TASK_ID'       => self::value_text( $data['task_id'] ?? '' ),
				'START'         => self::value_text( $data['start'] ?? '' ),
				'END'           => self::value_text( $data['end'] ?? '' ),
				'DURATION_MS'   => is_numeric( $data['duration_ms'] ?? null ) ? (int) $data['duration_ms'] : 0,
				'BILLABLE'      => self::yes_no( $data['billable'] ?? false ),
				'DESCRIPTION'   => self::value_text( $data['description'] ?? '' ),
				'USER_ID'       => self::value_text( $data['user_id'] ?? '' ),
			)
		);

		return true;
	}

	/**
	 * The start, in Unix milliseconds: the date and time given, in the site's time zone; midnight when no time is
	 * given.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return int
	 * @throws Action_Error_Exception When the date or time cannot be read.
	 */
	private static function start_ms( array $parsed ): int {
		$date = self::required_text( $parsed, 'START_DATE', esc_html_x( 'Start date', 'ClickUp', 'uncanny-automator' ) );
		$time = self::optional_text( $parsed, 'START_TIME' );

		try {
			$start = ( new Time_Utility( Automator()->get_date_format(), Automator()->get_time_format(), Automator()->get_timezone_string() ) )
				->to_timestamp( $date, '' === $time ? '12:00 AM' : $time );
		} catch ( \Exception $unreadable ) {
			$start = null;
		}

		if ( null === $start || $start < 0 ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The start date or time is not a date or time.', 'ClickUp', 'uncanny-automator' ) );
		}

		return (int) $start;
	}
}
