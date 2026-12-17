<?php
/**
 * Export a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Export_Presentation
 *
 * `POST /v3/google-slides/export-presentation`: a PDF or PowerPoint copy saved
 * in Drive (Google caps an export at 10 MB). Every run saves another file; the
 * answer is the file's id and link, never its bytes.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Export_Presentation extends App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_EXPORT_PRESENTATION' );
		$this->set_action_meta( 'PRESENTATION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Presentation 2: Format */
				esc_html_x( 'Export {{a presentation:%1$s}} as {{a format:%2$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta(),
				'FORMAT:' . $this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Export {{a presentation}} as {{a format}}', 'Google Slides', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_presentation_option_config( $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			array(
				'option_code'   => 'FORMAT',
				'label'         => esc_html_x( 'Format', 'Google Slides', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => true,
				'default_value' => 'pdf',
				'options'       => Google_Slides_App_Helpers::format_options(),
			),
			$this->helpers->get_folder_option_config(),
			array(
				'option_code'     => 'FILE_NAME',
				'label'           => esc_html_x( 'File name', 'Google Slides', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "Leave empty to use the presentation's title.", 'Google Slides', 'uncanny-automator' ),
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
			'EXPORTED_FILE_ID'        => array(
				'name' => esc_html_x( 'Exported file ID', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'EXPORTED_FILE_NAME'      => array(
				'name' => esc_html_x( 'Exported file name', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'EXPORTED_FILE_MIME_TYPE' => array(
				'name' => esc_html_x( 'Exported file MIME type', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'EXPORTED_FILE_URL'       => array(
				'name' => esc_html_x( 'Exported file URL', 'Google Slides', 'uncanny-automator' ),
				'type' => 'url',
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
		$result = $this->api->write( 'export_presentation', $this->request_body( $parsed ), $action_data );

		if ( $this->deferred( $result ) ) {
			return true;
		}

		return $this->process_job( $result, $parsed, $action_data );
	}

	/**
	 * Finish the step from the platform's answer: the `data` of a plain write, or a background job's completion
	 * envelope, whose answer sits under `data`. The exported file is no Google
	 * presentation, so it joins Drive's list of the account's files.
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
		$this->helpers->remember_created(
			array(
				'id'        => (string) ( $data['file_id'] ?? '' ),
				'name'      => (string) ( $data['name'] ?? '' ),
				'mime_type' => (string) ( $data['mime_type'] ?? '' ),
				'url'       => (string) ( $data['url'] ?? '' ),
			),
			$this->executing_connection_id()
		);
		$this->log_created(
			array(
				'EXPORTED_FILE_NAME' => $tokens['EXPORTED_FILE_NAME'],
				'EXPORTED_FILE_ID'   => $tokens['EXPORTED_FILE_ID'],
				'EXPORTED_FILE_URL'  => $tokens['EXPORTED_FILE_URL'],
			)
		);

		return true;
	}

	/**
	 * The route's fields.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed ) {
		$label  = esc_html_x( 'Format', 'Google Slides', 'uncanny-automator' );
		$body   = array(
			'presentation_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			'format'          => $this->helpers->one_of( $this->helpers->required( $parsed, 'FORMAT', $label ), Google_Slides_App_Helpers::format_options(), $label ),
		);
		$folder = $this->helpers->destination_folder( $parsed, 'FOLDER' );
		$name   = $this->helpers->optional( $parsed, 'FILE_NAME' );

		if ( '' !== $folder ) {
			$body['folder_id'] = $folder;
		}

		if ( '' !== $name ) {
			$body['file_name'] = $this->helpers->within( $name, Google_Slides_App_Helpers::MAX_NAME_LENGTH, esc_html_x( 'File name', 'Google Slides', 'uncanny-automator' ) );
		}

		return $body;
	}

	/**
	 * The token values: the exported file; '' for a link Drive didn't give.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'EXPORTED_FILE_ID'        => (string) ( $data['file_id'] ?? '' ),
			'EXPORTED_FILE_NAME'      => (string) ( $data['name'] ?? '' ),
			'EXPORTED_FILE_MIME_TYPE' => (string) ( $data['mime_type'] ?? '' ),
			'EXPORTED_FILE_URL'       => (string) ( $data['url'] ?? '' ),
		);
	}
}
