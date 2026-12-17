<?php
/**
 * Google Docs App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Docs;

use Exception;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\App_Integrations\Google_App_Helpers;
use Uncanny_Automator\App_Integrations\Google_File_Trigger_Helpers;

/**
 * Class Google_Docs_App_Helpers
 *
 * The fields every Google Docs action shares, the dropdowns they read from
 * Google Docs' list of the account's files (and Drive's folders) and from a
 * document's outline, and the checks an action makes before it calls. Under
 * `drive.file` the account reaches only files picked on a settings page or
 * made by a recipe, so a document or a folder is chosen from those lists or
 * given as a link, an id or a token.
 *
 * @property Google_Docs_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Docs
 *
 * @since 8.3.0
 */
class Google_Docs_App_Helpers extends App_Helpers {

	use Google_App_Helpers;
	use Google_File_Trigger_Helpers;

	/**
	 * The trigger intent: its connection is the one the Google Docs document triggers watch, so
	 * an event another connection delivered runs none of them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Docs_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Docs_Trigger_Intent();
	}

	/**
	 * A Google Doc's type.
	 */
	const DOCUMENT_MIME_TYPE = 'application/vnd.google-apps.document';

	/**
	 * The "All tabs" choice (R15): the route then reads or changes every tab.
	 */
	const ALL_TABS = '-1';

	/**
	 * The most placeholders one template fill takes (the route's rule).
	 */
	const MAX_PLACEHOLDERS = 200;

	//
	// File triggers.
	//

	/**
	 * Enable triggers' option, as Google_Docs_Webhooks names it.
	 *
	 * @return string
	 */
	public function google_triggers_switch_option() {
		return 'automator_google_docs_triggers_enabled';
	}

	/**
	 * The file triggers' codes, each with what it is about.
	 *
	 * @return array<string, string>
	 */
	public function google_trigger_codes() {
		return array(
			'GOOGLE_DOCS_DOCUMENT_UPDATED'     => 'updated',
			'GOOGLE_DOCS_DOCUMENT_RENAMED'     => 'renamed',
			'GOOGLE_DOCS_DOCUMENT_MOVED'       => 'moved',
			'GOOGLE_DOCS_DOCUMENT_DELETED'     => 'deleted',
			'GOOGLE_DOCS_DOCUMENT_RESTORED'    => 'restored',
			'GOOGLE_DOCS_DOCUMENT_UNAVAILABLE' => 'unavailable',
			'GOOGLE_DOCS_DOCUMENT_CREATED'     => 'created',
			'GOOGLE_DOCS_DOCUMENT_ADDED'       => 'added',
		);
	}

	/**
	 * What a site owner is told about the file triggers.
	 *
	 * @return Google_Docs_Trigger_Words
	 */
	public function google_trigger_words() {
		return new Google_Docs_Trigger_Words();
	}

	//
	// Fields.
	//

	/**
	 * A document field: the account's Google Docs, or a link, an id or a token.
	 *
	 * @param string $option_code The option code.
	 * @param string $label       The field's label.
	 *
	 * @return array
	 */
	public function get_document_option_config( $option_code = 'DOCUMENT', $label = '' ) {
		$label = '' === $label ? esc_html_x( 'Document', 'Google Docs', 'uncanny-automator' ) : $label;

		return $this->get_google_file_option_config( $option_code, $label, 'documents_strict' );
	}

	/**
	 * The folder a new file goes into: My Drive unless a folder is chosen.
	 *
	 * @return array
	 */
	public function get_folder_option_config() {
		return $this->get_google_destination_folder_option_config(
			'FOLDER',
			esc_html_x( 'Folder', 'Google Docs', 'uncanny-automator' ),
			'folders_strict'
		);
	}

	/**
	 * The tab of the document chosen in `DOCUMENT`.
	 *
	 * @param bool $with_all Whether "All tabs" is a choice, and the default.
	 *
	 * @return array
	 */
	public function get_tab_option_config( $with_all ) {
		$tab = array(
			'option_code'           => 'TAB',
			'label'                 => esc_html_x( 'Tab', 'Google Docs', 'uncanny-automator' ),
			'input_type'            => 'select',
			'required'              => false,
			'options'               => array(),
			'options_show_id'       => false,
			'supports_custom_value' => true,
			'placeholder'           => self::google_select_placeholder(),
			'remote_data'           => $this->remote_data_parent_config( $with_all ? 'tabs_all' : 'tabs_strict', array( 'DOCUMENT' ) ),
			'description'           => $with_all
				? esc_html_x( 'Every tab, unless you choose one.', 'Google Docs', 'uncanny-automator' )
				: esc_html_x( 'The first tab, unless you choose one.', 'Google Docs', 'uncanny-automator' ),
		);

		if ( $with_all ) {
			$tab['default_value'] = self::ALL_TABS;
		}

		return $tab;
	}

	/**
	 * The formats a Google Doc exports to.
	 *
	 * @return array
	 */
	public static function export_format_options() {
		return self::options(
			array(
				'pdf'  => esc_html_x( 'PDF', 'Google Docs', 'uncanny-automator' ),
				'docx' => esc_html_x( 'Word (.docx)', 'Google Docs', 'uncanny-automator' ),
				'odt'  => esc_html_x( 'OpenDocument text (.odt)', 'Google Docs', 'uncanny-automator' ),
				'rtf'  => esc_html_x( 'Rich text (.rtf)', 'Google Docs', 'uncanny-automator' ),
				'txt'  => esc_html_x( 'Plain text (.txt)', 'Google Docs', 'uncanny-automator' ),
				'html' => esc_html_x( 'Web page (.html)', 'Google Docs', 'uncanny-automator' ),
				'md'   => esc_html_x( 'Markdown (.md)', 'Google Docs', 'uncanny-automator' ),
				'epub' => esc_html_x( 'EPUB (.epub)', 'Google Docs', 'uncanny-automator' ),
			)
		);
	}

	/**
	 * How the content of a new document is written.
	 *
	 * @return array
	 */
	public static function content_format_options() {
		return self::options(
			array(
				'text'     => esc_html_x( 'Plain text', 'Google Docs', 'uncanny-automator' ),
				'html'     => esc_html_x( 'HTML', 'Google Docs', 'uncanny-automator' ),
				'markdown' => esc_html_x( 'Markdown', 'Google Docs', 'uncanny-automator' ),
			)
		);
	}

	/**
	 * Where added text goes.
	 *
	 * @return array
	 */
	public static function position_options() {
		return self::options(
			array(
				'end'         => esc_html_x( 'At the end', 'Google Docs', 'uncanny-automator' ),
				'start'       => esc_html_x( 'At the start', 'Google Docs', 'uncanny-automator' ),
				'named_range' => esc_html_x( 'At a named range', 'Google Docs', 'uncanny-automator' ),
			)
		);
	}

	/**
	 * The paragraph styles added text can take.
	 *
	 * @return array
	 */
	public static function paragraph_style_options() {
		$styles = array(
			'NORMAL_TEXT' => esc_html_x( 'Normal text', 'Google Docs', 'uncanny-automator' ),
			'TITLE'       => esc_html_x( 'Title', 'Google Docs', 'uncanny-automator' ),
			'SUBTITLE'    => esc_html_x( 'Subtitle', 'Google Docs', 'uncanny-automator' ),
		);

		for ( $level = 1; $level <= 6; $level++ ) {
			$styles[ 'HEADING_' . $level ] = sprintf(
				/* translators: %d: the heading level, 1 to 6 */
				esc_html_x( 'Heading %d', 'Google Docs', 'uncanny-automator' ),
				$level
			);
		}

		return self::options( $styles );
	}

	//
	// Dropdowns.
	//

	/**
	 * The documents picked on the Google Docs settings page and the ones Docs'
	 * steps made.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_documents_strict( $request ): array {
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
	 * "All tabs", then the tabs of the document chosen in `DOCUMENT`.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tabs_all( $request ): array {
		$all = array(
			'text'  => esc_html_x( 'All tabs', 'Google Docs', 'uncanny-automator' ),
			'value' => self::ALL_TABS,
		);

		return $this->outline_options(
			$request,
			'DOCUMENT',
			static function ( array $outline ) use ( $all ): array {
				return array_merge( array( $all ), self::tab_options( $outline ) );
			}
		);
	}

	/**
	 * The tabs of the document chosen in `DOCUMENT`.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_tabs_strict( $request ): array {
		return $this->outline_options(
			$request,
			'DOCUMENT',
			static function ( array $outline ): array {
				return self::tab_options( $outline );
			}
		);
	}

	/**
	 * The named ranges of the tab chosen in `TAB` (the first tab when none is
	 * chosen) of the document chosen in `DOCUMENT`.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_named_ranges_strict( $request ): array {
		$tab_id = self::field_value( $request, 'TAB' );

		return $this->outline_options(
			$request,
			'DOCUMENT',
			static function ( array $outline ) use ( $tab_id ): array {
				$tab   = self::tab_of( $outline, $tab_id );
				$names = is_array( $tab['named_ranges'] ?? null ) ? $tab['named_ranges'] : array();
				$names = array_values( array_unique( array_filter( array_map( 'strval', $names ), 'strlen' ) ) );

				return self::options( array_combine( $names, $names ) );
			}
		);
	}

	/**
	 * One repeater row per placeholder of the template chosen in `TEMPLATE`.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 *
	 * @return array
	 */
	protected function remote_data_get_placeholders_strict( $request ): array {
		$template = self::field_value( $request, 'TEMPLATE' );

		if ( '' === $template ) {
			return $this->remote_data_success( array(), 'rows' );
		}

		try {
			$outline = $this->api->get_document_outline( $template );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage(), 'rows' );
		}

		$rows = array();

		foreach ( (array) ( $outline['placeholders'] ?? array() ) as $name ) {
			if ( is_string( $name ) && '' !== $name ) {
				$rows[] = array(
					'PLACEHOLDER_NAME'  => $name,
					'PLACEHOLDER_VALUE' => '',
				);
			}
		}

		return $this->remote_data_success( $rows, 'rows' );
	}

	/**
	 * Options built from the outline of the document a parent field holds;
	 * none while the field is empty.
	 *
	 * @param \Uncanny_Automator\App\Transports\Restful\Remote_Data\Remote_Data_Request $request The remote-data request.
	 * @param string                                                                     $document_field The document field.
	 * @param callable                                                                   $build          Outline to options.
	 *
	 * @return array
	 */
	private function outline_options( $request, $document_field, callable $build ) {
		$document = self::field_value( $request, $document_field );

		if ( '' === $document ) {
			return $this->remote_data_success( array() );
		}

		try {
			$outline = $this->api->get_document_outline( $document );
		} catch ( Exception $e ) {
			return $this->remote_data_error( $e->getMessage() );
		}

		return $this->remote_data_success( $build( $outline ) );
	}

	/**
	 * The outline's tabs as options, a nested tab indented under its parent.
	 *
	 * @param array $outline The document's outline.
	 *
	 * @return array
	 */
	private static function tab_options( array $outline ) {
		$options = array();

		foreach ( (array) ( $outline['tabs'] ?? array() ) as $tab ) {
			if ( ! is_array( $tab ) || '' === (string) ( $tab['tab_id'] ?? '' ) ) {
				continue;
			}

			$title     = (string) ( $tab['title'] ?? '' );
			$options[] = array(
				'text'  => str_repeat( '- ', max( 0, (int) ( $tab['nesting_level'] ?? 0 ) ) ) . ( '' === $title ? (string) $tab['tab_id'] : $title ),
				'value' => (string) $tab['tab_id'],
			);
		}

		return $options;
	}

	/**
	 * The outline's tab with `$tab_id`, or its first tab when `$tab_id` is
	 * empty or not in the outline.
	 *
	 * @param array  $outline The document's outline.
	 * @param string $tab_id  The tab.
	 *
	 * @return array
	 */
	private static function tab_of( array $outline, $tab_id ) {
		$tabs = array_values( array_filter( (array) ( $outline['tabs'] ?? array() ), 'is_array' ) );

		foreach ( $tabs as $tab ) {
			if ( '' !== $tab_id && (string) ( $tab['tab_id'] ?? '' ) === $tab_id ) {
				return $tab;
			}
		}

		return $tabs[0] ?? array();
	}

	/**
	 * Values and labels as select options.
	 *
	 * @param array<string, string> $labels Each value's label.
	 *
	 * @return array
	 */
	private static function options( array $labels ) {
		$options = array();

		foreach ( $labels as $value => $text ) {
			$options[] = array(
				'text'  => $text,
				'value' => (string) $value,
			);
		}

		return $options;
	}

	//
	// Checks before a call.
	//

	/**
	 * A tab field's value as the route takes it: null for "All tabs" or no
	 * choice, which sends none, else the tab's id.
	 *
	 * @param array $parsed The parsed field values.
	 *
	 * @return string|null
	 */
	public function tab( array $parsed ) {
		$tab = $this->optional( $parsed, 'TAB' );

		return '' === $tab || self::ALL_TABS === $tab ? null : $tab;
	}
}
