<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Update {{a comment}}.
 *
 * `update-comment`: the comment's text, and its assignee and whether it is resolved when given.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Comment_Update extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_COMMENT_UPDATE' );
		$this->set_action_meta( 'COMMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Update {{a comment}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Comment
				esc_html_x( 'Update {{a comment:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
			array(
				$this->helpers->get_comment_option_config( $this->get_action_meta() ),
				array(
					'option_code'     => 'COMMENT_TEXT',
					'label'           => esc_html_x( 'Comment text', 'ClickUp', 'uncanny-automator' ),
					'input_type'      => 'textarea',
					'required'        => true,
					'supports_tokens' => true,
				),
				$this->helpers->get_assignee_option_config(),
				array(
					'option_code'           => 'RESOLVED',
					'label'                 => esc_html_x( 'Resolved', 'ClickUp', 'uncanny-automator' ),
					'input_type'            => 'select',
					'required'              => false,
					'supports_custom_value' => false,
					'default_value'         => '',
					'options'               => array(
						array(
							'value' => '',
							'text'  => esc_html_x( 'Leave unchanged in ClickUp', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'yes',
							'text'  => esc_html_x( 'Resolved', 'ClickUp', 'uncanny-automator' ),
						),
						array(
							'value' => 'no',
							'text'  => esc_html_x( 'Not resolved', 'ClickUp', 'uncanny-automator' ),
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
			'COMMENT_ID'   => array(
				'name' => esc_html_x( 'Comment ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'TASK_ID'      => array(
				'name' => esc_html_x( 'Task ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'COMMENT_TEXT' => array(
				'name' => esc_html_x( 'Comment text', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'RESOLVED'     => array(
				'name' => esc_html_x( 'Resolved', 'ClickUp', 'uncanny-automator' ),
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
			'comment_id'   => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'Comment', 'ClickUp', 'uncanny-automator' ) ),
			'comment_text' => self::comment_text( $parsed, esc_html_x( 'Comment text', 'ClickUp', 'uncanny-automator' ) ),
		);

		$assignee = self::user_id( $parsed, 'ASSIGNEE', esc_html_x( 'Assignee', 'ClickUp', 'uncanny-automator' ) );
		if ( null !== $assignee ) {
			$body['assignee'] = $assignee;
		}

		$resolved = self::optional_text( $parsed, 'RESOLVED' );
		if ( 'yes' === $resolved || 'no' === $resolved ) {
			$body['resolved'] = 'yes' === $resolved;
		}

		return $this->write_v3( 'update-comment', $body, $parsed, $action_data );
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
				'COMMENT_ID'   => self::value_text( $data['comment_id'] ?? '' ),
				'TASK_ID'      => self::value_text( $data['task_id'] ?? '' ),
				'COMMENT_TEXT' => self::value_text( $data['comment_text'] ?? '' ),
				// The platform answers null when the request left it unchanged: ClickUp has no read of one comment, so it isn't known.
				'RESOLVED'     => isset( $data['resolved'] ) ? self::yes_no( $data['resolved'] ) : '',
			)
		);

		return true;
	}
}
