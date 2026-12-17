<?php
/**
 * Create a form in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Create_Form
 *
 * `POST /v3/google-forms/create-form`. Google makes every new form unpublished;
 * the route then sets the description, moves the form into the folder, sets
 * the status and, when asked and every earlier step landed, lets anyone with
 * the link respond. A step that didn't happen comes back as a warning beside
 * the form, and the step completes with a notice listing it (the shared
 * action path); the form is never made twice.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Create_Form extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_CREATE_FORM' );
		$this->set_action_meta( 'FORM_TITLE' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the form.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Form title */
				esc_html_x( 'Create {{a form:%1$s}}', 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Create {{a form}}', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_action_meta(),
				'label'           => esc_html_x( 'Title', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'The title responders see.', 'Google Forms', 'uncanny-automator' ),
			),
			array(
				'option_code'     => 'FORM_DESCRIPTION',
				'label'           => esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => false,
				'supports_tokens' => true,
			),
			$this->helpers->get_folder_option_config(),
			array(
				'option_code'     => 'DOCUMENT_TITLE',
				'label'           => esc_html_x( 'File name in Google Drive', 'Google Forms', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Leave empty to use the title.', 'Google Forms', 'uncanny-automator' ),
			),
			$this->helpers->get_publish_state_option_config(),
			$this->helpers->get_anyone_with_link_option_config(),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Forms_Form_Tokens::define(),
			array(
				'FORM_FOLDER_ID'        => array(
					'name' => esc_html_x( 'Folder ID', 'Google Forms', 'uncanny-automator' ),
					'type' => 'text',
				),
				'FORM_ANYONE_WITH_LINK' => array(
					'name' => esc_html_x( 'Anyone with the link can respond', 'Google Forms', 'uncanny-automator' ),
					'type' => 'text',
				),
			)
		);
	}

	/**
	 * Process the action: one write with the action's data, or a wait for the background job the platform accepted.
	 *
	 * @param int   $user_id     User ID.
	 * @param array $action_data Action data.
	 * @param int   $recipe_id   Recipe ID.
	 * @param array $args        Additional arguments.
	 * @param array $parsed      Parsed values.
	 *
	 * @return bool
	 * @throws Action_Error_Exception When a field breaks a rule or the platform refuses.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {
		$result = $this->api->write( 'create_form', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The new form joins the Google account's list.
	 *
	 * @param array $response    The answer, or the job's completion envelope.
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$tokens = $this->token_values( $data, $parsed );

		$this->hydrate_tokens( $tokens );
		$this->helpers->remember_created( Google_Forms_Form_Tokens::list_entry( $data ), $this->executing_connection_id() );
		$this->log_created(
			array(
				'FORM_TITLE'         => $tokens['FORM_TITLE'],
				'FORM_ID'            => $tokens['FORM_ID'],
				'FORM_EDIT_URL'      => $tokens['FORM_EDIT_URL'],
				'FORM_RESPONDER_URL' => $tokens['FORM_RESPONDER_URL'],
			)
		);

		return true;
	}

	/**
	 * The route's fields; an empty optional field is left out.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$state            = $this->helpers->publish_state( $parsed );
		$anyone_with_link = $this->helpers->checked( $parsed, 'ANYONE_WITH_LINK' );

		$this->helpers->link_needs_a_published_form( $state, $anyone_with_link );

		$body = array(
			'title' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Title', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'Title', 'Google Forms', 'uncanny-automator' ) ),
			'state' => $state,
		);

		$optional = array(
			'description'    => $this->helpers->within( $this->helpers->optional( $parsed, 'FORM_DESCRIPTION' ), Google_Forms_App_Helpers::MAX_DESCRIPTION_LENGTH, esc_html_x( 'Description', 'Google Forms', 'uncanny-automator' ) ),
			'document_title' => $this->helpers->within( $this->helpers->optional( $parsed, 'DOCUMENT_TITLE' ), Google_Forms_App_Helpers::MAX_TITLE_LENGTH, esc_html_x( 'File name in Google Drive', 'Google Forms', 'uncanny-automator' ) ),
			'folder_id'      => $this->helpers->within( $this->helpers->destination_folder( $parsed, 'FOLDER' ), Google_Forms_App_Helpers::MAX_FOLDER_ID_LENGTH, esc_html_x( 'Folder', 'Google Forms', 'uncanny-automator' ) ),
		);

		$body = array_merge( $body, array_filter( $optional, 'strlen' ) );

		if ( $anyone_with_link ) {
			$body['anyone_with_link'] = true;
		}

		return $body;
	}

	/**
	 * The token values: the new form, its folder and whether anyone with the link may respond.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array_merge(
			Google_Forms_Form_Tokens::hydrate( $data ),
			array(
				'FORM_FOLDER_ID'        => Google_Forms_Form_Tokens::text( $data, 'folder_id' ),
				'FORM_ANYONE_WITH_LINK' => Google_Forms_App_Helpers::yes_no( $data['anyone_with_link'] ?? false ),
			)
		);
	}
}
