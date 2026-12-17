<?php

namespace Uncanny_Automator\Integrations\ClickUp;

/**
 * Action: Create {{a folder}}.
 *
 * `create-folder`: a Folder in the picked Space, named as given.
 *
 * @package Uncanny_Automator\Integrations\ClickUp
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
class Folder_Create extends \Uncanny_Automator\Recipe\App_Action {

	use ClickUp_V3_Action;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'CLICKUP' );
		$this->set_action_code( 'CLICKUP_FOLDER_CREATE' );
		$this->set_action_meta( 'NAME' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/clickup/' ) );
		$this->set_readable_sentence( esc_html_x( 'Create {{a folder}}', 'ClickUp', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Folder name
				esc_html_x( 'Create {{a folder:%1$s}}', 'ClickUp', 'uncanny-automator' ),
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
			$this->get_space_option_config(),
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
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
			'FOLDER_ID'   => array(
				'name' => esc_html_x( 'Folder ID', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FOLDER_NAME' => array(
				'name' => esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'SPACE_ID'    => array(
				'name' => esc_html_x( 'Space ID', 'ClickUp', 'uncanny-automator' ),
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
			'space_id' => self::clickup_id( $parsed, 'SPACE', esc_html_x( 'Space', 'ClickUp', 'uncanny-automator' ) ),
			'name'     => self::required_text( $parsed, $this->get_action_meta(), esc_html_x( 'Folder name', 'ClickUp', 'uncanny-automator' ) ),
		);

		return $this->write_v3( 'create-folder', $body, $parsed, $action_data );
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
				'FOLDER_ID'   => self::value_text( $data['folder_id'] ?? '' ),
				'FOLDER_NAME' => self::value_text( $data['name'] ?? '' ),
				'SPACE_ID'    => self::value_text( $data['space_id'] ?? '' ),
			)
		);

		return true;
	}
}
