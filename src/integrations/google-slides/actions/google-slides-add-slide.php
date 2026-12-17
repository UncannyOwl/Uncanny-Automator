<?php
/**
 * Add a slide to a Google Slides presentation
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Slides_Add_Slide
 *
 * `POST /v3/google-slides/add-slide`: one slide on a layout of the deck, its
 * title and body in the layout's placeholders. The slide gets an id from the
 * run, the step and the loop entity, so a repeat of the step answers the slide
 * the first run made instead of adding a second one.
 *
 * @property Google_Slides_App_Helpers $helpers
 * @property Google_Slides_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_Add_Slide extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SLIDES' );
		$this->set_action_code( 'GOOGLE_SLIDES_ADD_SLIDE' );
		$this->set_action_meta( 'PRESENTATION' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Presentation */
				esc_html_x( 'Add a slide to {{a presentation:%1$s}}', 'Google Slides', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add a slide to {{a presentation}}', 'Google Slides', 'uncanny-automator' ) );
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
				'option_code'              => 'LAYOUT',
				'input_type'               => 'select',
				'label'                    => esc_html_x( 'Layout', 'Google Slides', 'uncanny-automator' ),
				'required'                 => false,
				'options'                  => array(),
				'options_show_id'          => false,
				'supports_custom_value'    => true,
				'supports_tokens'          => true,
				'custom_value_description' => esc_html_x( 'A layout ID of the presentation.', 'Google Slides', 'uncanny-automator' ),
				'description'              => esc_html_x( 'Leave empty for the "Title and body" layout, or a blank slide with no title or body.', 'Google Slides', 'uncanny-automator' ),
				'placeholder'              => $this->helpers::google_select_placeholder(),
				'remote_data'              => $this->helpers->remote_data_parent_config( 'layouts_strict', array( $this->get_action_meta() ) ),
			),
			array(
				'option_code'     => 'SLIDE_TITLE',
				'label'           => esc_html_x( 'Title', 'Google Slides', 'uncanny-automator' ),
				'input_type'      => 'text',
				'required'        => false,
				'supports_tokens' => true,
				'description'     => esc_html_x( "Goes into the layout's title placeholder. A layout without one refuses a title.", 'Google Slides', 'uncanny-automator' ),
			),
			array(
				'option_code'      => 'SLIDE_BODY',
				'label'            => esc_html_x( 'Body', 'Google Slides', 'uncanny-automator' ),
				'input_type'       => 'textarea',
				'supports_tinymce' => false,
				'required'         => false,
				'supports_tokens'  => true,
				'description'      => esc_html_x( "Goes into the layout's body or subtitle placeholder. A layout with neither refuses it.", 'Google Slides', 'uncanny-automator' ),
			),
			array(
				'option_code' => 'POSITION',
				'label'       => esc_html_x( 'Position', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'int',
				'min_number'  => 0,
				'required'    => false,
				'description' => esc_html_x( '0 is the first slide. Leave empty to add the slide at the end.', 'Google Slides', 'uncanny-automator' ),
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
			'SLIDE_ID'       => array(
				'name' => esc_html_x( 'Slide ID', 'Google Slides', 'uncanny-automator' ),
				'type' => 'text',
			),
			'SLIDE_POSITION' => array(
				'name' => esc_html_x( 'Slide position', 'Google Slides', 'uncanny-automator' ),
				'type' => 'int',
			),
			'LAYOUT_ID'      => array(
				'name' => esc_html_x( 'Layout ID', 'Google Slides', 'uncanny-automator' ),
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
		$result = $this->api->write( 'add_slide', $this->request_body( $parsed, (array) $action_data ), $action_data );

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
	 * The route's fields, with the slide's own id.
	 *
	 * @param array $parsed      The parsed field values.
	 * @param array $action_data The action data.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a field breaks a rule.
	 */
	protected function request_body( array $parsed, array $action_data = array() ) {
		$body     = array(
			'presentation_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Presentation', 'Google Slides', 'uncanny-automator' ) ),
		);
		$optional = array(
			'layout_id' => $this->helpers->optional( $parsed, 'LAYOUT' ),
			'title'     => $this->helpers->optional( $parsed, 'SLIDE_TITLE' ),
			'body'      => $this->helpers->optional( $parsed, 'SLIDE_BODY' ),
		);

		foreach ( $optional as $key => $value ) {
			if ( '' !== $value ) {
				$body[ $key ] = $value;
			}
		}

		$position = $this->helpers->optional( $parsed, 'POSITION' );

		if ( '' !== $position ) {
			if ( ! ctype_digit( $position ) ) {
				throw Action_Error_Exception::validation_failed(
					esc_html_x( 'Position is a whole number: 0 is the first slide.', 'Google Slides', 'uncanny-automator' )
				);
			}

			$body['position'] = (int) $position;
		}

		$slide_id = Google_Slides_App_Helpers::object_id( $action_data );

		if ( null !== $slide_id ) {
			$body['slide_id'] = $slide_id;
		}

		return $body;
	}

	/**
	 * The token values: the new slide; '' for a layout Google didn't name.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array(
			'SLIDE_ID'       => (string) ( $data['slide_id'] ?? '' ),
			'SLIDE_POSITION' => (int) ( $data['index'] ?? 0 ),
			'LAYOUT_ID'      => (string) ( $data['layout_id'] ?? '' ),
		);
	}
}
