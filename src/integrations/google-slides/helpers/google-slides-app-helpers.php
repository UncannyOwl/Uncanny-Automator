<?php
/**
 * Google Slides App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Slides;

use Exception;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\Google_App_Helpers;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Helpers;

/**
 * Class Google_Slides_App_Helpers
 *
 * The fields every Google Slides action shares, the dropdowns they read (Google
 * Slides' list of the account's files, and a presentation's slides, layouts and
 * `{{tags}}`), and the checks made before a call. Under `drive.file` the
 * account reaches only presentations picked on a settings page or made by a
 * recipe, so a presentation is chosen from that list or given as a link, an id
 * or a token.
 *
 * @property Google_Slides_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Slides
 *
 * @since 8.3.0
 */
class Google_Slides_App_Helpers extends App_Helpers {

	use Google_App_Helpers;
	use Google_File_Trigger_Helpers;

	/**
	 * The trigger intent: its connection is the one the Google Slides presentation triggers watch, so
	 * an event another connection delivered runs none of them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Slides_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Slides_Trigger_Intent();
	}

	/**
	 * The Google type of a presentation.
	 */
	const PRESENTATION_MIME_TYPE = 'application/vnd.google-apps.presentation';

	/**
	 * The most a title or a file name may hold.
	 */
	const MAX_NAME_LENGTH = 255;

	/**
	 * The most an image link may hold.
	 */
	const MAX_IMAGE_URL_LENGTH = 2048;

	/**
	 * The most text replacements one call takes.
	 */
	const MAX_TEXT_REPLACEMENTS = 100;

	/**
	 * The most image replacements one call takes.
	 */
	const MAX_IMAGE_REPLACEMENTS = 20;

	/**
	 * The most characters an object id Slides takes may hold.
	 */
	const MAX_OBJECT_ID_LENGTH = 50;

	//
	// File triggers.
	//

	/**
	 * Enable triggers' option, as Google_Slides_Webhooks names it.
	 *
	 * @return string
	 */
	public function google_triggers_switch_option() {
		return 'automator_google_slides_triggers_enabled';
	}

	/**
	 * The file triggers' codes, each with what it is about.
	 *
	 * @return array<string, string>
	 */
	public function google_trigger_codes() {
		return array(
			'GOOGLE_SLIDES_PRESENTATION_UPDATED'     => 'updated',
			'GOOGLE_SLIDES_PRESENTATION_RENAMED'     => 'renamed',
			'GOOGLE_SLIDES_PRESENTATION_MOVED'       => 'moved',
			'GOOGLE_SLIDES_PRESENTATION_DELETED'     => 'deleted',
			'GOOGLE_SLIDES_PRESENTATION_RESTORED'    => 'restored',
			'GOOGLE_SLIDES_PRESENTATION_UNAVAILABLE' => 'unavailable',
			'GOOGLE_SLIDES_PRESENTATION_CREATED'     => 'created',
			'GOOGLE_SLIDES_PRESENTATION_ADDED'       => 'added',
		);
	}

	/**
	 * What a site owner is told about the file triggers.
	 *
	 * @return Google_Slides_Trigger_Words
	 */
	public function google_trigger_words() {
		return new Google_Slides_Trigger_Words();
	}

	//
	// Fields.
	//

	/**
	 * A presentation select: the account's presentations, or a link, an id or
	 * a token.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The field's label.
	 *
	 * @return array
	 */
	public function get_presentation_option_config( $option_code, $label ) {
		return $this->get_google_file_option_config( $option_code, $label, 'presentations_strict' );
	}

	/**
	 * Where a new file goes: My Drive unless one of the account's folders, a
	 * folder's link or id, or a token is chosen. A destination is reached by
	 * its id when the account may add files there, picked or not.
	 *
	 * @param string $option_code The option code.
	 *
	 * @return array
	 */
	public function get_folder_option_config( $option_code = 'FOLDER' ) {
		return $this->get_google_destination_folder_option_config(
			$option_code,
			esc_html_x( 'Folder', 'Google Slides', 'uncanny-automator' ),
			'folders_strict'
		);
	}

	/**
	 * A slide of the presentation chosen in `PRESENTATION`, or a slide id or a
	 * token. A new step starts with no slide chosen, which is every slide where
	 * the slide is optional.
	 *
	 * @param bool $required Whether the step needs a slide.
	 *
	 * @return array
	 */
	public function get_slide_option_config( $required = true ) {
		return array(
			'option_code'              => 'SLIDE',
			'input_type'               => 'select',
			'label'                    => esc_html_x( 'Slide', 'Google Slides', 'uncanny-automator' ),
			'placeholder'              => self::google_select_placeholder(),
			'required'                 => (bool) $required,
			'options'                  => array(),
			'options_show_id'          => false,
			'supports_custom_value'    => true,
			'supports_tokens'          => true,
			'custom_value_description' => esc_html_x( 'A slide ID, or a token from an earlier step.', 'Google Slides', 'uncanny-automator' ),
			'description'              => $required ? '' : esc_html_x( 'Leave empty for every slide.', 'Google Slides', 'uncanny-automator' ),
			'remote_data'              => $this->remote_data_parent_config( 'slides_strict', array( 'PRESENTATION' ) ),
		);
	}

	/**
	 * Whether text matching is case-sensitive.
	 *
	 * @return array
	 */
	public function get_match_case_option_config() {
		return array(
			'option_code'   => 'MATCH_CASE',
			'label'         => esc_html_x( 'Match case', 'Google Slides', 'uncanny-automator' ),
			'input_type'    => 'checkbox',
			'is_toggle'     => true,
			'required'      => false,
			'default_value' => true,
		);
	}

	/**
	 * How an image fills the shape it replaces.
	 *
	 * @return array
	 */
	public function get_replace_method_option_config() {
		return array(
			'option_code'   => 'REPLACE_METHOD',
			'label'         => esc_html_x( 'Image fit', 'Google Slides', 'uncanny-automator' ),
			'input_type'    => 'select',
			'required'      => false,
			'default_value' => 'CENTER_INSIDE',
			'options'       => self::replace_method_options(),
		);
	}

	/**
	 * A repeater of `{{tags}}` and their values, its rows read from the
	 * presentation chosen in `$parent`; the person may add rows of their own.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The field's label.
	 * @param string $parent_code The presentation field the rows are read from.
	 * @param bool   $images      Whether the values are image links (else text).
	 * @param bool   $required    Whether the step needs a row.
	 *
	 * @return array
	 */
	public function get_placeholders_option_config( $option_code, $label, $parent_code, $images, $required ) {
		$value = $images
			? array(
				'option_code' => 'IMAGE_URL',
				'label'       => esc_html_x( 'Image URL', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'text',
				'options'     => array(),
			)
			: array(
				'option_code' => 'REPLACE',
				'label'       => esc_html_x( 'Replace with', 'Google Slides', 'uncanny-automator' ),
				'input_type'  => 'text',
				'options'     => array(),
			);

		return array(
			'option_code'       => $option_code,
			'input_type'        => 'repeater',
			'relevant_tokens'   => array(),
			'label'             => $label,
			'required'          => (bool) $required,
			'add_row_button'    => esc_html_x( 'Add a placeholder', 'Google Slides', 'uncanny-automator' ),
			'remove_row_button' => esc_html_x( 'Remove', 'Google Slides', 'uncanny-automator' ),
			'description'       => $images
				? esc_html_x( 'Shapes holding only the placeholder become the image. Use a public image link.', 'Google Slides', 'uncanny-automator' )
				: esc_html_x( 'An empty value removes the placeholder.', 'Google Slides', 'uncanny-automator' ),
			'fields'            => array(
				array(
					'option_code' => 'FIND',
					'label'       => esc_html_x( 'Placeholder', 'Google Slides', 'uncanny-automator' ),
					'input_type'  => 'text',
					'required'    => true,
					'options'     => array(),
				),
				$value,
			),
			'remote_data'       => $this->remote_data_with_mapping_column(
				$this->remote_data_parent_config( $images ? 'image_placeholder_rows' : 'text_placeholder_rows', array( $parent_code ) ),
				'FIND'
			),
		);
	}

	/**
	 * The file formats Slides exports to, as select options.
	 *
	 * @return array
	 */
	public static function format_options() {
		return array(
			array(
				'text'  => esc_html_x( 'PDF', 'Google Slides', 'uncanny-automator' ),
				'value' => 'pdf',
			),
			array(
				'text'  => esc_html_x( 'PowerPoint', 'Google Slides', 'uncanny-automator' ),
				'value' => 'pptx',
			),
		);
	}

	/**
	 * How an image fills a shape, as select options.
	 *
	 * @return array
	 */
	public static function replace_method_options() {
		return array(
			array(
				'text'  => esc_html_x( 'Fit inside the shape', 'Google Slides', 'uncanny-automator' ),
				'value' => 'CENTER_INSIDE',
			),
			array(
				'text'  => esc_html_x( 'Fill the shape and crop', 'Google Slides', 'uncanny-automator' ),
				'value' => 'CENTER_CROP',
			),
		);
	}

	//
	// Dropdowns.
	//

	/**
	 * The presentations picked on the Google Slides settings page and the ones
	 * Slides' steps made.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_presentations_strict( $request ): array {
		return $this->remote_data_success( $this->google_file_options() );
	}

	/**
	 * My Drive, then the folders picked on the Google Drive settings page or
	 * made by Drive's steps.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_folders_strict( $request ): array {
		return $this->remote_data_success( $this->google_destination_folder_options() );
	}

	/**
	 * The slides of the presentation chosen in `PRESENTATION`, read from Slides
	 * (price 0): "3. Pricing", the title or else the first line of text.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_slides_strict( $request ): array {
		$presentation = self::field_value( $request, 'PRESENTATION' );

		if ( '' === $presentation ) {
			return $this->remote_data_success( array() );
		}

		try {
			$slides = $this->api->slides( $presentation );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		return $this->remote_data_success( self::slide_options( $slides ) );
	}

	/**
	 * The layouts of the presentation chosen in `PRESENTATION` (price 0).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_layouts_strict( $request ): array {
		$presentation = self::field_value( $request, 'PRESENTATION' );

		if ( '' === $presentation ) {
			return $this->remote_data_success( array() );
		}

		try {
			$layouts = $this->api->layouts( $presentation );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		return $this->remote_data_success( self::layout_options( $layouts ) );
	}

	/**
	 * One repeater row per `{{tag}}` of the chosen template or presentation,
	 * its value empty (price 0).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_text_placeholder_rows( $request ): array {
		return $this->placeholder_rows( $request, false );
	}

	/**
	 * One repeater row per `{{tag}}` a shape holds alone, which an image can
	 * replace (price 0).
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_image_placeholder_rows( $request ): array {
		return $this->placeholder_rows( $request, true );
	}

	/**
	 * Placeholder rows for a repeater, under `rows`.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 * @param bool                                                                     $images  Whether the rows are image placeholders.
	 *
	 * @return array
	 */
	private function placeholder_rows( $request, $images ) {
		$presentation = self::field_value( $request, 'TEMPLATE' );

		if ( '' === $presentation ) {
			$presentation = self::field_value( $request, 'PRESENTATION' );
		}

		if ( '' === $presentation ) {
			return $this->remote_data_error( esc_html_x( 'Choose a presentation first.', 'Google Slides', 'uncanny-automator' ), 'rows' );
		}

		try {
			$placeholders = $this->api->placeholders( $presentation );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'rows' );
		}

		$rows = array();

		foreach ( $placeholders as $placeholder ) {
			$tag = is_array( $placeholder ) ? (string) ( $placeholder['placeholder'] ?? '' ) : '';

			if ( '' === $tag || ( $images && true !== ( $placeholder['fills_shape'] ?? false ) ) ) {
				continue;
			}

			$rows[] = $images
				? array(
					'FIND'      => $tag,
					'IMAGE_URL' => '',
				)
				: array(
					'FIND'    => $tag,
					'REPLACE' => '',
				);
		}

		return $this->remote_data_success( $rows, 'rows' );
	}

	/**
	 * Slides as select options, numbered from 1.
	 *
	 * @param array $slides The slides as `get-presentation` answers them.
	 *
	 * @return array
	 */
	private static function slide_options( array $slides ) {
		$options = array();

		foreach ( $slides as $slide ) {
			if ( ! is_array( $slide ) || '' === (string) ( $slide['slide_id'] ?? '' ) ) {
				continue;
			}

			$options[] = array(
				'text'  => self::slide_label( $slide ),
				'value' => (string) $slide['slide_id'],
			);
		}

		return $options;
	}

	/**
	 * What a slide is called in the slide dropdown.
	 *
	 * @param array $slide One slide as `get-presentation` answers it.
	 *
	 * @return string
	 */
	private static function slide_label( array $slide ) {
		$number = (int) ( $slide['index'] ?? 0 ) + 1;
		$name   = trim( (string) ( $slide['title'] ?? '' ) );

		if ( '' === $name ) {
			$lines = preg_split( '/\R/', trim( (string) ( $slide['text'] ?? '' ) ) );
			$name  = trim( (string) ( $lines[0] ?? '' ) );
		}

		if ( '' === $name ) {
			$name = esc_html_x( 'Untitled slide', 'Google Slides', 'uncanny-automator' );
		}

		return $number . '. ' . $name;
	}

	/**
	 * Layouts as select options: the name Slides shows, else Google's.
	 *
	 * @param array $layouts The layouts as `list-layouts` answers them.
	 *
	 * @return array
	 */
	private static function layout_options( array $layouts ) {
		$options = array();

		foreach ( $layouts as $layout ) {
			$id = is_array( $layout ) ? (string) ( $layout['layout_id'] ?? '' ) : '';

			if ( '' === $id ) {
				continue;
			}

			$name = (string) ( $layout['display_name'] ?? '' );

			if ( '' === $name ) {
				$name = (string) ( $layout['name'] ?? '' );
			}

			$options[] = array(
				'text'  => '' !== $name ? $name : $id,
				'value' => $id,
			);
		}

		return $options;
	}

	//
	// Checks made before a call.
	//

	/**
	 * A repeater's rows with a placeholder, each as `array( find, value )`
	 * under the route's names; rows without a placeholder are left out, and
	 * with `$needs_value` so are rows without a value, before the count.
	 *
	 * @param array  $parsed      The parsed field values.
	 * @param string $code        The repeater's option code.
	 * @param string $value_key   The row's value column: `REPLACE` or `IMAGE_URL`.
	 * @param string $send_as     The route's name for the value: `replace` or `image_url`.
	 * @param int    $max         The most rows the route takes.
	 * @param string $label       The field's label, for the message.
	 * @param bool   $needs_value Whether a row without a value is left out (an image tag with no link).
	 *
	 * @return array
	 * @throws Action_Error_Exception When there are more rows than the route takes.
	 */
	public function placeholder_pairs( array $parsed, $code, $value_key, $send_as, $max, $label, $needs_value = false ) {
		$raw  = $parsed[ $code ] ?? '';
		$rows = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$find  = is_array( $row ) ? trim( (string) ( $row['FIND'] ?? '' ) ) : '';
			$value = is_array( $row ) ? (string) ( $row[ $value_key ] ?? '' ) : '';

			if ( '' === $find || ( $needs_value && '' === trim( $value ) ) ) {
				continue;
			}

			$out[] = array(
				'find'   => $find,
				$send_as => $value,
			);
		}

		if ( count( $out ) > $max ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: the field's label, 2: the most rows it takes */
					esc_html_x( '%1$s can hold at most %2$d placeholders.', 'Google Slides', 'uncanny-automator' ),
					esc_html( $label ),
					(int) $max
				)
			);
		}

		return $out;
	}

	/**
	 * Two numbers that go together, both or neither: `array( a, b )`, or null
	 * when both are empty.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $first  The first field's option code.
	 * @param string $second The second field's option code.
	 * @param string $label  What the pair is, for the message.
	 *
	 * @return array|null
	 * @throws Action_Error_Exception When only one is given, or one is not a number.
	 */
	public function number_pair( array $parsed, $first, $second, $label ) {
		$a = $this->optional( $parsed, $first );
		$b = $this->optional( $parsed, $second );

		if ( '' === $a && '' === $b ) {
			return null;
		}

		if ( '' === $a || '' === $b || ! is_numeric( $a ) || ! is_numeric( $b ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: what the pair is, e.g. "the size" */
					esc_html_x( 'Give both numbers of %s, or neither.', 'Google Slides', 'uncanny-automator' ),
					esc_html( $label )
				)
			);
		}

		return array( (float) $a, (float) $b );
	}

	/**
	 * The id a step gives the slide or image it makes, so a repeat of the step
	 * finds what the first run made instead of making another: the site, the
	 * run, the step and, inside a loop, the loop's entity. The site is part of
	 * it because two sites can write into one shared deck with the same run and
	 * step numbers. No id when the action data names no run or step.
	 *
	 * @param array $action_data The action data.
	 *
	 * @return string|null `ua_<site>_<run>_<step>_<entity>`, at most 50 characters.
	 */
	public static function object_id( array $action_data ) {
		$run    = absint( $action_data['recipe_log_id'] ?? 0 );
		$step   = absint( $action_data['ID'] ?? 0 );
		$entity = is_array( $action_data['loop'] ?? null ) ? absint( $action_data['loop']['entity_id'] ?? 0 ) : 0;

		if ( 0 === $run || 0 === $step ) {
			return null;
		}

		$id = sprintf( 'ua_%s_%d_%d_%d', self::site_hash(), $run, $step, $entity );

		return strlen( $id ) <= self::MAX_OBJECT_ID_LENGTH ? $id : null;
	}

	/**
	 * Six hex characters naming this site: its Automator site id, or its home URL
	 * when it has none yet. The same on every run of the site, so a resent step
	 * keeps its id.
	 *
	 * @return string
	 */
	private static function site_hash() {
		$site = (string) automator_get_option( 'automator_site_uuid', '' );

		return substr( hash( 'sha256', '' !== $site ? $site : home_url() ), 0, 6 );
	}

	/**
	 * A presentation a step made, as the account's list keeps it.
	 *
	 * @param array $data The answer's `data`: `presentation_id`, `title`, `url`.
	 *
	 * @return array
	 */
	public static function presentation_entry( array $data ) {
		return array(
			'id'        => (string) ( $data['presentation_id'] ?? '' ),
			'name'      => (string) ( $data['title'] ?? '' ),
			'mime_type' => self::PRESENTATION_MIME_TYPE,
			'url'       => (string) ( $data['url'] ?? '' ),
		);
	}
}
