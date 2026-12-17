<?php
/**
 * Set a form's status in Google Forms
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Forms_Set_Form_Status
 *
 * `POST /v3/google-forms/set-publish-state`: one action for opening, closing
 * and unpublishing a form, and for letting anyone with the link respond or
 * stopping it. The route is idempotent, so a re-run is safe.
 *
 * @property Google_Forms_App_Helpers $helpers
 * @property Google_Forms_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Set_Form_Status extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_FORMS' );
		$this->set_action_code( 'GOOGLE_FORMS_SET_FORM_STATUS' );
		$this->set_action_meta( 'FORM' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Form 2: Status */
				esc_html_x( "Set {{a form's:%1\$s}} status to {{a status:%2\$s}}", 'Google Forms', 'uncanny-automator' ),
				$this->get_action_meta(),
				'PUBLISH_STATE:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( "Set {{a form's}} status to {{a status}}", 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$state = $this->helpers->get_publish_state_option_config();
		$all   = Google_Forms_App_Helpers::publish_state_options();

		// A form whose status a recipe sets is mostly being opened or closed: the published states come first.
		$state['options']               = array( $all[1], $all[2], $all[0] );
		$state['supports_custom_value'] = true;
		$state['supports_tokens']       = true;
		unset( $state['default_value'] );

		return array(
			$this->helpers->get_form_option_config( $this->get_action_meta() ),
			$state,
			array(
				'option_code'   => 'ANYONE_WITH_LINK',
				'label'         => esc_html_x( 'Anyone with the link can respond', 'Google Forms', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => Google_Forms_App_Helpers::LEAVE,
				'options'       => Google_Forms_App_Helpers::leave_or(
					array(
						'true'  => esc_html_x( 'Yes', 'Google Forms', 'uncanny-automator' ),
						'false' => esc_html_x( 'No', 'Google Forms', 'uncanny-automator' ),
					)
				),
				'description'   => esc_html_x( 'Lets people outside your Google Workspace respond without signing in. The form must be published.', 'Google Forms', 'uncanny-automator' ),
			),
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'FORM_ID'               => array(
				'name' => esc_html_x( 'Form ID', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_PUBLISH_STATE'    => array(
				'name' => esc_html_x( 'Form status', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FORM_ANYONE_WITH_LINK' => array(
				'name' => esc_html_x( 'Anyone with the link can respond', 'Google Forms', 'uncanny-automator' ),
				'type' => 'text',
			),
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
		$result = $this->api->write( 'set_publish_state', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`.
	 *
	 * @param array $response    The answer, or the job's completion envelope.
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return bool
	 */
	protected function process_job( array $response, array $parsed, array $action_data ): bool {
		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;

		$this->hydrate_tokens( $this->token_values( $data, $parsed ) );

		return true;
	}

	/**
	 * The route's fields; "Leave as it is" sends no `anyone_with_link`.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule or the status is blank.
	 */
	protected function request_body( array $parsed ) {
		// A status left blank (a token empty on this run) is refused, never read as "Unpublished".
		$this->helpers->required( $parsed, 'PUBLISH_STATE', esc_html_x( 'Status', 'Google Forms', 'uncanny-automator' ) );

		$state = $this->helpers->publish_state( $parsed );
		$link  = trim( (string) ( $parsed['ANYONE_WITH_LINK'] ?? Google_Forms_App_Helpers::LEAVE ) );

		$this->helpers->one_of( $link, Google_Forms_App_Helpers::leave_or( array_fill_keys( array( 'true', 'false' ), '' ) ), esc_html_x( 'Anyone with the link can respond', 'Google Forms', 'uncanny-automator' ) );
		$this->helpers->link_needs_a_published_form( $state, 'true' === $link );

		$body = array(
			'form_id' => $this->helpers->within( $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ), Google_Forms_App_Helpers::MAX_FORM_ID_LENGTH, esc_html_x( 'Form', 'Google Forms', 'uncanny-automator' ) ),
			'state'   => $state,
		);

		if ( Google_Forms_App_Helpers::LEAVE !== $link ) {
			$body['anyone_with_link'] = 'true' === $link;
		}

		return $body;
	}

	/**
	 * The token values: the form's status and its link permission, read after the change.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'FORM_ID'               => Google_Forms_Form_Tokens::text( $data, 'form_id' ),
			'FORM_PUBLISH_STATE'    => Google_Forms_Form_Tokens::text( $data, 'publish_state' ),
			'FORM_ANYONE_WITH_LINK' => Google_Forms_App_Helpers::yes_no( $data['anyone_with_link'] ?? false ),
		);
	}
}
