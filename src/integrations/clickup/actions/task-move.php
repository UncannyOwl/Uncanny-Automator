<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;

/**
 * Action: Move {{a task}} to {{a list}}.
 *
 * `move-task`: the task's home List changes, within the picked team, with each status mapping given (a status of
 * the current List and the status of the new List it becomes).
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Task_Move extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_TASK_MOVE' );
		$this->set_action_meta( 'TO_LIST' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Move {{a task}} to {{a list}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Task, %2$s: List
				esc_html_x( 'Move {{a task:%1$s}} to {{a list:%2$s}}', 'ClickUp', 'uncanny-automator' ),
				'TASK',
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
		return array_merge(
			$this->task_fields(),
			$this->helpers->get_destination_list_option_configs(),
			array(
				array(
					'option_code'     => 'STATUS_MAPPINGS',
					'label'           => esc_html_x( 'Status mappings', 'ClickUp', 'uncanny-automator' ),
					'description'     => esc_html_x( 'Optional: which status of the new list each status of the current list becomes.', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'repeater',
					'relevant_tokens' => array(),
					'required'        => false,
					'fields'          => array(
						array(
							'option_code' => 'FROM',
							'label'       => esc_html_x( 'Status in the current list', 'ClickUp', 'uncanny-automator' ),
							'input_type'  => 'text',
						),
						array(
							'option_code' => 'TO',
							'label'       => esc_html_x( 'Status in the new list', 'ClickUp', 'uncanny-automator' ),
							'input_type'  => 'text',
						),
					),
				),
			)
		);
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'TASK_ID' => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'LIST_ID' => array(
				'name' => esc_html_x( 'List ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'MOVED'   => array(
				'name' => esc_html_x( 'Moved', 'ClickUp', 'uncanny-automator' ),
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
		$body = array(
			'team_id' => self::team_id( $parsed ),
			'task_id' => self::task_id( $parsed, 'TASK', esc_html_x( 'Task', 'ClickUp', 'uncanny-automator' ) ),
			'list_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'List', 'ClickUp', 'uncanny-automator' ) ),
		);

		$mappings = self::status_mappings( $parsed );
		if ( array() !== $mappings ) {
			$body['status_mappings'] = $mappings;
		}

		return $this->write_v3( 'move-task', $body, $parsed, $action_data );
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
				'TASK_ID' => self::value_text( $data['task_id'] ?? '' ),
				'LIST_ID' => self::value_text( $data['list_id'] ?? '' ),
				'MOVED'   => self::yes_no( $data['moved'] ?? false ),
			)
		);

		return true;
	}

	/**
	 * The status mappings given, rows left empty skipped.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array<int, array{from: string, to: string}>
	 * @throws Action_Error_Exception When a row names one status but not the other, or there are more than 100.
	 */
	private static function status_mappings( array $parsed ): array {
		$rows     = json_decode( (string) ( $parsed['STATUS_MAPPINGS'] ?? '' ), true );
		$mappings = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$from = is_array( $row ) ? self::optional_text( $row, 'FROM' ) : '';
			$to   = is_array( $row ) ? self::optional_text( $row, 'TO' ) : '';

			if ( '' === $from && '' === $to ) {
				continue;
			}

			if ( '' === $from || '' === $to ) {
				throw Action_Error_Exception::validation_failed( esc_html_x( 'Each status mapping needs a status in the current list and one in the new list.', 'ClickUp', 'uncanny-automator' ) );
			}

			$mappings[] = array(
				'from' => $from,
				'to'   => $to,
			);
		}

		if ( count( $mappings ) > 100 ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'ClickUp takes at most 100 status mappings.', 'ClickUp', 'uncanny-automator' ) );
		}

		return $mappings;
	}
}
