<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Delete {{a comment}}.
 *
 * `delete-comment`. Dangerous (R11): the comment is deleted from the ClickUp account.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Comment_Delete extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_COMMENT_DELETE' );
		$this->set_action_meta( 'COMMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Delete {{a comment}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Comment
				esc_html_x( 'Delete {{a comment:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
		return array_merge( $this->task_fields(), array( $this->helpers->get_comment_option_config( $this->get_action_meta() ) ) );
	}

	/**
	 * Define the action's tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'COMMENT_ID' => array(
				'name' => esc_html_x( 'Comment ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'DELETED'    => array(
				'name' => esc_html_x( 'Deleted', 'ClickUp', 'uncanny-automator' ),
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
		$body = array( 'comment_id' => self::clickup_id( $parsed, $this->get_action_meta(), esc_html_x( 'Comment', 'ClickUp', 'uncanny-automator' ) ) );

		return $this->write_v3( 'delete-comment', $body, $parsed, $action_data );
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
				'COMMENT_ID' => self::value_text( $data['comment_id'] ?? '' ),
				'DELETED'    => self::yes_no( $data['deleted'] ?? false ),
			)
		);

		return true;
	}
}
