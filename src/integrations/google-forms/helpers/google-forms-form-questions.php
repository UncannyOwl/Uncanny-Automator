<?php
/**
 * Google Forms Form Questions
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Exception;

/**
 * The chosen form's questions, read with `get-form` (price 0) when a response
 * trigger ("{{A form}} receives a response" or "A response to {{a form}} is
 * updated") is saved (the lead's G30), so the trigger's tokens are named from
 * them with no platform call when tokens are defined, in the builder or at a
 * run.
 *
 * Listens to `automator_event_trigger_created`,
 * `automator_event_trigger_fields_changed` and
 * `automator_event_trigger_status_changed`, so builder, Agent and
 * automator_*() saves alike reach it, as Facebook Lead Ads caches a form's
 * questions. A trigger is read when it is added, when its form changes, and
 * when it is switched on without the questions of its form (a copied or
 * imported trigger). A read that fails is logged, and what was stored is kept.
 *
 * The trigger post keeps `google_forms_questions`: JSON of the form id the
 * questions were read from and, for each question, its id, title, type and
 * grid title, which is all a token's name needs. Kept off the builder's field
 * map, and carried by a same-site copy.
 *
 * @since 8.3.0
 */
final class Google_Forms_Form_Questions {

	/** @var Google_Forms_App_Helpers */
	private $helpers;

	/** @var callable( string ): void */
	private $log;

	/**
	 * @param Google_Forms_App_Helpers $helpers The integration's helpers, with their API.
	 * @param callable|null            $log     Receives one line for a read that failed.
	 */
	public function __construct( $helpers, $log = null ) {
		$this->helpers = $helpers;
		$this->log     = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Forms_Form_Questions', true );
		};
	}

	/**
	 * Listen to every trigger save, and keep the questions off the builder's
	 * field map and on a copy.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'automator_event_trigger_created', array( $this, 'cache' ) );
		add_action( 'automator_event_trigger_fields_changed', array( $this, 'cache' ) );
		add_action( 'automator_event_trigger_status_changed', array( $this, 'cache' ) );
		add_filter( 'automator_item_structural_meta_keys', array( $this, 'add_meta_key' ) );
		add_filter( 'automator_item_copy_meta_keys', array( $this, 'add_meta_key' ) );
	}

	/**
	 * The meta keys collected so far, plus the stored questions'.
	 *
	 * @param mixed $keys Meta keys.
	 *
	 * @return array
	 */
	public function add_meta_key( $keys ) {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = 'google_forms_questions';

		return $keys;
	}

	/**
	 * Read and store the questions of a response trigger's form, when the save
	 * calls for it.
	 *
	 * @param mixed $change The trigger_created, trigger_fields_changed or trigger_status_changed payload.
	 *
	 * @return void
	 */
	public function cache( $change ) {
		if ( ! is_object( $change ) || ! method_exists( $change, 'to_array' ) ) {
			return;
		}

		$data       = (array) $change->to_array();
		$trigger_id = (int) ( $data['item_id'] ?? 0 );
		if ( 'trigger' !== ( $data['item_type'] ?? '' ) || 1 > $trigger_id || ! in_array( get_post_meta( $trigger_id, 'code', true ), array( 'GOOGLE_FORMS_RESPONSE_RECEIVED', 'GOOGLE_FORMS_RESPONSE_UPDATED' ), true ) ) {
			return;
		}

		$meta    = array(
			'FORM'                   => get_post_meta( $trigger_id, 'FORM', true ),
			'google_forms_questions' => get_post_meta( $trigger_id, 'google_forms_questions', true ),
		);
		$form_id = is_string( $meta['FORM'] ) ? $meta['FORM'] : '';
		if ( '' === $form_id || ! $this->called_for( $data, $meta ) ) {
			return;
		}

		try {
			$form = $this->helpers->read_form( $form_id );
		} catch ( Exception $e ) {
			( $this->log )( sprintf( 'Google Forms could not read the questions of the form of trigger %d, so its question tokens are as they were: %s', $trigger_id, $e->getMessage() ) );
			return;
		}

		$questions = array();
		foreach ( is_array( $form['questions'] ?? null ) ? $form['questions'] : array() as $question ) {
			if ( is_array( $question ) && is_string( $question['question_id'] ?? null ) && '' !== $question['question_id'] ) {
				$questions[] = array(
					'question_id' => $question['question_id'],
					'title'       => is_string( $question['title'] ?? null ) ? $question['title'] : '',
					'type'        => is_string( $question['type'] ?? null ) ? $question['type'] : '',
					'grid_title'  => is_string( $question['grid_title'] ?? null ) ? $question['grid_title'] : '',
				);
			}
		}

		update_post_meta(
			$trigger_id,
			'google_forms_questions',
			wp_slash(
				(string) wp_json_encode(
					array(
						'form_id'   => $form_id,
						'questions' => $questions,
					)
				)
			)
		);
	}

	/**
	 * The questions stored for a trigger's meta, only when they were read from
	 * the form the trigger names now; none otherwise.
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function stored( array $meta ) {
		$form_id = isset( $meta['FORM'] ) && is_string( $meta['FORM'] ) ? $meta['FORM'] : '';
		$stored  = isset( $meta['google_forms_questions'] ) && is_string( $meta['google_forms_questions'] ) ? json_decode( $meta['google_forms_questions'], true ) : null;

		if ( '' === $form_id || ! is_array( $stored ) || ( $stored['form_id'] ?? null ) !== $form_id || ! is_array( $stored['questions'] ?? null ) ) {
			return array();
		}

		return array_values( array_filter( $stored['questions'], 'is_array' ) );
	}

	/**
	 * Whether a save calls for a read: a new trigger; a change of its form; or
	 * a switch-on of a trigger without the questions of its form.
	 *
	 * @param array $data The payload, as an array.
	 * @param array $meta The trigger's form and stored questions.
	 *
	 * @return bool
	 */
	private function called_for( array $data, array $meta ) {
		if ( isset( $data['fields'] ) ) {
			return in_array( 'FORM', (array) $data['fields'], true );
		}

		if ( isset( $data['new_status'] ) ) {
			return 'publish' === $data['new_status'] && array() === $this->stored( $meta ) && ! $this->read_empty( $meta );
		}

		return true;
	}

	/**
	 * Whether the form's questions were read and it has none: nothing to read again.
	 *
	 * @param array $meta The trigger's form and stored questions.
	 *
	 * @return bool
	 */
	private function read_empty( array $meta ) {
		$stored = is_string( $meta['google_forms_questions'] ) ? json_decode( $meta['google_forms_questions'], true ) : null;

		return is_array( $stored ) && ( $stored['form_id'] ?? null ) === $meta['FORM'] && array() === ( $stored['questions'] ?? null );
	}
}
