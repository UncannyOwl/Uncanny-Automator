<?php
/**
 * Add text to a document in Google Docs
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\App_Action;

/**
 * Class Google_Docs_Add_Text
 *
 * `POST /v3/google-docs/insert-text`: at the end or the start of a tab the
 * text is its own paragraph; at a named range it goes inline where the range
 * begins.
 *
 * @property Google_Docs_App_Helpers $helpers
 * @property Google_Docs_Api_Caller  $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_Add_Text extends App_Action {

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_DOCS' );
		$this->set_action_code( 'GOOGLE_DOCS_ADD_TEXT' );
		$this->set_action_meta( 'DOCUMENT' );
		$this->set_requires_user( false );
		$this->set_is_pro( false );
		// Text goes to Google as typed: the runner's paragraph tags would show in the document.
		$this->set_wpautop( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: Document */
				esc_html_x( 'Add text to {{a document:%1$s}}', 'Google Docs', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'Add text to {{a document}}', 'Google Docs', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_document_option_config( $this->get_action_meta() ),
			array(
				'option_code'     => 'TEXT',
				'label'           => esc_html_x( 'Text', 'Google Docs', 'uncanny-automator' ),
				'input_type'      => 'textarea',
				'required'        => true,
				'supports_tokens' => true,
				'description'     => esc_html_x( 'Each new line starts a new paragraph.', 'Google Docs', 'uncanny-automator' ),
			),
			array(
				'option_code'   => 'POSITION',
				'label'         => esc_html_x( 'Position', 'Google Docs', 'uncanny-automator' ),
				'input_type'    => 'select',
				'required'      => false,
				'default_value' => 'end',
				'options'       => Google_Docs_App_Helpers::position_options(),
				'description'   => esc_html_x( 'At the end or start, the text is its own paragraph. At a named range, it goes inline.', 'Google Docs', 'uncanny-automator' ),
			),
			array(
				'option_code'           => 'NAMED_RANGE',
				'label'                 => esc_html_x( 'Named range', 'Google Docs', 'uncanny-automator' ),
				'input_type'            => 'select',
				'required'              => false,
				'options'               => array(),
				'options_show_id'       => false,
				'supports_custom_value' => true,
				'supports_tokens'       => true,
				'placeholder'           => $this->helpers::google_select_placeholder(),
				'remote_data'           => $this->helpers->remote_data_parent_config( 'named_ranges_strict', array( $this->get_action_meta(), 'TAB' ) ),
				'description'           => esc_html_x( 'Needed for a named range. Only documents made by a script have them.', 'Google Docs', 'uncanny-automator' ),
			),
			$this->helpers->get_tab_option_config( false ),
			array(
				'option_code' => 'PARAGRAPH_STYLE',
				'label'       => esc_html_x( 'Paragraph style', 'Google Docs', 'uncanny-automator' ),
				'input_type'  => 'select',
				'required'    => false,
				'options'     => Google_Docs_App_Helpers::paragraph_style_options(),
			),
			$this->format_checkbox( 'BOLD', esc_html_x( 'Bold', 'Google Docs', 'uncanny-automator' ) ),
			$this->format_checkbox( 'ITALIC', esc_html_x( 'Italic', 'Google Docs', 'uncanny-automator' ) ),
			$this->format_checkbox( 'UNDERLINE', esc_html_x( 'Underline', 'Google Docs', 'uncanny-automator' ) ),
		);
	}

	/**
	 * A text-format checkbox, off by default.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The label.
	 *
	 * @return array
	 */
	private function format_checkbox( $option_code, $label ) {
		return array(
			'option_code'   => $option_code,
			'label'         => $label,
			'input_type'    => 'checkbox',
			'is_toggle'     => true,
			'required'      => false,
			'default_value' => false,
		);
	}

	/**
	 * Define tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array_merge(
			Google_Docs_Document_Tokens::define_document( false ),
			Google_Docs_Document_Tokens::define_tab()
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
		$result = $this->api->write( 'insert_text', $this->request_body( $parsed ), $action_data );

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
	 * The route's fields; a format is sent only when it is on.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 * @throws Action_Error_Exception When a required field is empty or a choice is not one of the field's.
	 */
	protected function request_body( array $parsed ) {
		$position_label = esc_html_x( 'Position', 'Google Docs', 'uncanny-automator' );
		$position       = $this->helpers->optional( $parsed, 'POSITION' );
		$position       = $this->helpers->one_of( '' === $position ? 'end' : $position, Google_Docs_App_Helpers::position_options(), $position_label );

		$body = array(
			'document_id' => $this->helpers->required( $parsed, $this->get_action_meta(), esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ) ),
			'text'        => $this->helpers->required_text( $parsed, 'TEXT', esc_html_x( 'Text', 'Google Docs', 'uncanny-automator' ) ),
			'position'    => $position,
		);

		if ( 'named_range' === $position ) {
			$body['named_range'] = $this->helpers->required( $parsed, 'NAMED_RANGE', esc_html_x( 'Named range', 'Google Docs', 'uncanny-automator' ) );
		}

		$tab = $this->helpers->tab( $parsed );

		if ( null !== $tab ) {
			$body['tab_id'] = $tab;
		}

		$style = $this->helpers->optional( $parsed, 'PARAGRAPH_STYLE' );

		if ( '' !== $style ) {
			$body['paragraph_style'] = $this->helpers->one_of( $style, Google_Docs_App_Helpers::paragraph_style_options(), esc_html_x( 'Paragraph style', 'Google Docs', 'uncanny-automator' ) );
		}

		foreach ( array( 'BOLD', 'ITALIC', 'UNDERLINE' ) as $code ) {
			if ( $this->helpers->checked( $parsed, $code ) ) {
				$body[ strtolower( $code ) ] = true;
			}
		}

		return $body;
	}

	/**
	 * The token values: the document and the tab the text went into.
	 *
	 * @param array $data   The answer's `data`.
	 * @param array $parsed The parsed field values.
	 *
	 * @return array
	 */
	protected function token_values( array $data, array $parsed ) {
		return array_merge(
			Google_Docs_Document_Tokens::hydrate_document( $data, false ),
			Google_Docs_Document_Tokens::hydrate_tab( $data )
		);
	}
}
