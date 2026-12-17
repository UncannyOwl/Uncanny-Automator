<?php
/**
 * Add an image to a slide of a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Insert_Image
 *
 * `POST /v3/google-slides/insert-image`: Google fetches the image once, from
 * the public internet, and keeps a copy. The image gets an id from the run,
 * the step and the loop entity, so a repeat of the step answers the image the
 * first run added instead of adding a second one.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Insert_Image extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_INSERT_IMAGE' );
		$this->set_action_meta( 'PRESENTATION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: 1: Slide 2: Presentation */
				esc_html_x( 'Add an image to {{a slide:%1$s}} in {{a presentation:%2$s}}', 'Google Slides', 'uncanny-automator' ),
				'SLIDE:' . $this->get_action_meta(),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add an image to {{a slide}} in {{a presentation}}', 'Google Slides', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		$points = esc_html_x( 'In points. Give both or neither.', 'Google Slides', 'uncanny-automator' );

		return array(
			$this->helpers->get_presentation_option_config( $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			$this->helpers->get_slide_option_config( true ),
			array(
				'option_code'     => 'IMAGE_URL',
				'label'           => esc_html_x( 'Image URL', 'Google Slides', 'uncanny-automator' ),
				'input_type'      => 'url',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'A public link to a PNG, JPEG or GIF under 50 MB.', 'Google Slides', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'WIDTH',
				'label'       => esc_html_x( 'Width', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'float',
				'required'    => false,
				'description' => $points,
			),
			array(
				'option_code' => 'HEIGHT',
				'label'       => esc_html_x( 'Height', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'float',
				'required'    => false,
				'description' => $points,
			),
			array(
				'option_code' => 'X',
				'label'       => esc_html_x( 'Distance from the left', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'float',
				'required'    => false,
				'description' => $points,
			),
			array(
				'option_code' => 'Y',
				'label'       => esc_html_x( 'Distance from the top', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'float',
				'required'    => false,
				'description' => $points,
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
			'IMAGE_ID' => array(
				'name' => esc_html_x( 'Image ID', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'SLIDE_ID' => array(
				'name' => esc_html_x( 'Slide ID', 'Google Slides', 'uncanny-automator' ),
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
		$result = $this->api->write( 'insert_image', $this->request_body( $parsed, (array) $action_data ), $action_data );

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
	 * The route's fields, with the image's own id.
	 *
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed, array $action_data = array() ) {
		$label = esc_html_x( 'Image URL', 'Google Slides', 'uncanny-automator' );
		$body  = array(
			'presentation_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
			'slide_id'        => $this->helpers->required( $parsed, 'SLIDE', esc_html_x( 'Slide', 'Google Slides', 'uncanny-automator' ) ),
			'image_url'       => $this->helpers->within( $this->helpers->required( $parsed, 'IMAGE_URL', $label ), Google_Slides_App_Helpers::MAX_IMAGE_URL_LENGTH, $label ),
		);
		$size  = $this->helpers->number_pair( $parsed, 'WIDTH', 'HEIGHT', esc_html_x( 'the size (width and height)', 'Google Slides', 'uncanny-automator' ) );
		$place = $this->helpers->number_pair( $parsed, 'X', 'Y', esc_html_x( 'the position (distance from the left and from the top)', 'Google Slides', 'uncanny-automator' ) );

		if ( null !== $size ) {
			list( $body['width'], $body['height'] ) = $size;
		}

		if ( null !== $place ) {
			list( $body['x'], $body['y'] ) = $place;
		}

		$image_id = Google_Slides_App_Helpers::object_id( $action_data );

		if ( null !== $image_id ) {
			$body['image_id'] = $image_id;
		}

		return $body;
	}

	/**
	 * The token values: the image and the slide it is on.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'IMAGE_ID' => (string) ( $data['image_id'] ?? '' ),
			'SLIDE_ID' => (string) ( $data['slide_id'] ?? '' ),
		);
	}
}
