<?php

namespace Uncanny_Automator\Integrations\HubSpot;

use Exception;
use Uncanny_Automator\Trigger_Index;

/**
 * The chosen form's fields, read with `list-form-fields` (price 0) when "A form
 * is submitted in HubSpot" is saved, so the trigger offers one token a field
 * with no platform call when tokens are defined, in the builder or at a run
 * (Google Forms keeps a form's questions the same way).
 *
 * Listens to `automator_event_trigger_created`,
 * `automator_event_trigger_fields_changed` and
 * `automator_event_trigger_status_changed`, so builder, Agent and
 * automator_*() saves alike reach it. A trigger is read when it is added, when
 * its form changes, and when it is switched on without the fields of its form
 * (a copied or imported trigger). A read that fails is logged, and what was
 * stored is kept.
 *
 * The trigger post keeps `hubspot_form_fields`: JSON of the form id the fields
 * were read from and, for each field, its name (a submission's `values` are
 * keyed by it), label and type. Kept off the builder's field map, and carried
 * by a same-site copy. Core rebuilds the trigger index a run reads on
 * `automator_event_recipe_changed`, before the item events this listens to, so
 * a write rebuilds it again: a submission right after the save has its tokens.
 *
 * Each read also leaves the form's labels in the core label store
 * (`automator_vendor_field_labels()`, per connection), so a label renamed in
 * HubSpot reaches every trigger on the form at the next read of it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class HubSpot_Form_Fields {

	/** The trigger post's meta that keeps the fields. */
	const META = 'hubspot_form_fields';

	/**
	 * @var HubSpot_App_Helpers
	 */
	private $helpers;

	/**
	 * @var callable( string ): void
	 */
	private $log;

	/**
	 * @param HubSpot_App_Helpers $helpers The integration's helpers, with their API.
	 * @param callable|null       $log     Receives one line for a read that failed.
	 */
	public function __construct( $helpers, $log = null ) {
		$this->helpers = $helpers;
		$this->log     = $log ?? static function ( $message ) {
			automator_log( $message, 'HubSpot_Form_Fields', true );
		};
	}

	/**
	 * Listen to every trigger save, and keep the fields off the builder's field map and on a copy.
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
	 * The meta keys collected so far, plus the stored fields'.
	 *
	 * @param mixed $keys Meta keys.
	 *
	 * @return array
	 */
	public function add_meta_key( $keys ) {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = self::META;

		return $keys;
	}

	/**
	 * Read and store the fields of a form trigger's form, when the save calls for it.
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
		if ( 'trigger' !== ( $data['item_type'] ?? '' ) || 1 > $trigger_id || 'HUBSPOT_FORM_SUBMITTED' !== get_post_meta( $trigger_id, 'code', true ) ) {
			return;
		}

		$meta    = array(
			'HUBSPOT_FORM' => get_post_meta( $trigger_id, 'HUBSPOT_FORM', true ),
			self::META     => get_post_meta( $trigger_id, self::META, true ),
		);
		$form_id = HubSpot_Timed_Watch::form_id( $meta['HUBSPOT_FORM'] );
		if ( '' === $form_id || ! $this->called_for( $data, $meta ) ) {
			return;
		}

		try {
			$response = $this->helpers->read_form_fields( $form_id );
		} catch ( Exception $e ) {
			( $this->log )( sprintf( 'HubSpot could not read the fields of the form of trigger %d, so its field tokens are as they were: %s', $trigger_id, $e->getMessage() ) );
			return;
		}

		$data   = is_array( $response['data'] ?? null ) ? $response['data'] : array();
		$fields = array();
		foreach ( is_array( $data['fields'] ?? null ) ? $data['fields'] : array() as $field ) {
			$name = is_array( $field ) && is_string( $field['name'] ?? null ) ? $field['name'] : '';
			if ( '' === $name || isset( $fields[ $name ] ) ) {
				continue;
			}
			$fields[ $name ] = array(
				'name'  => $name,
				'label' => is_string( $field['label'] ?? null ) ? $field['label'] : '',
				'type'  => is_string( $field['type'] ?? null ) ? $field['type'] : '',
			);
		}

		$this->helpers->remember_form_field_labels( $form_id, array_values( $fields ) );

		update_post_meta(
			$trigger_id,
			self::META,
			wp_slash(
				(string) wp_json_encode(
					array(
						'form_id' => $form_id,
						'fields'  => array_values( $fields ),
					)
				)
			)
		);

		Trigger_Index::get_instance()->rebuild();
	}

	/**
	 * The fields stored for a trigger's meta, only when they were read from the form the trigger names now; none
	 * otherwise. Each has a token id of its own.
	 *
	 * @param array $meta The trigger's meta.
	 *
	 * @return array<int, array{name: string, label: string, type: string, token: string}>
	 */
	public static function stored( array $meta ) {
		$form_id = HubSpot_Timed_Watch::form_id( $meta['HUBSPOT_FORM'] ?? null );
		$stored  = is_string( $meta[ self::META ] ?? null ) ? json_decode( $meta[ self::META ], true ) : null;

		if ( '' === $form_id || ! is_array( $stored ) || ( $stored['form_id'] ?? null ) !== $form_id || ! is_array( $stored['fields'] ?? null ) ) {
			return array();
		}

		$fields = array();
		foreach ( $stored['fields'] as $field ) {
			if ( is_array( $field ) && is_string( $field['name'] ?? null ) && '' !== $field['name'] ) {
				$fields[] = array(
					'name'  => $field['name'],
					'label' => is_string( $field['label'] ?? null ) ? $field['label'] : '',
					'type'  => is_string( $field['type'] ?? null ) ? $field['type'] : '',
					'token' => self::token_id( $field['name'] ),
				);
			}
		}

		return $fields;
	}

	/**
	 * The fields, each named by the label the latest read of their form gave (the core label store), else as
	 * stored. A field another trigger's save of the same form renamed is named anew; one the read didn't list keeps
	 * its stored label.
	 *
	 * @since 8.3.0
	 *
	 * @param array<int, array{name: string, label: string, type: string, token: string}> $fields The stored fields.
	 * @param array<string, string>                                                        $labels The form's labels, by field name.
	 *
	 * @return array<int, array{name: string, label: string, type: string, token: string}>
	 */
	public static function labelled( array $fields, array $labels ) {
		foreach ( $fields as $i => $field ) {
			if ( isset( $labels[ $field['name'] ] ) ) {
				$fields[ $i ]['label'] = $labels[ $field['name'] ];
			}
		}

		return $fields;
	}

	/**
	 * A field's token id: `FIELD_` and its name when the name is letters, digits, `_` and `-` (a token is parsed by
	 * its colons), else `FIELDX_` and 16 hex of the name's SHA-1 (HubSpot names an object's field `0-2/name`). The two
	 * prefixes differ, so a name never takes another's id.
	 *
	 * @param string $name The field's name.
	 *
	 * @return string
	 */
	public static function token_id( $name ) {
		return 1 === preg_match( '/\A[A-Za-z0-9_-]{1,100}\z/', $name ) ? 'FIELD_' . $name : 'FIELDX_' . substr( sha1( $name ), 0, 16 );
	}

	/**
	 * Whether a save calls for a read: a new trigger; a change of its form; or a switch-on of a trigger without the
	 * fields of its form.
	 *
	 * @param array $data The payload, as an array.
	 * @param array $meta The trigger's form and stored fields.
	 *
	 * @return bool
	 */
	private function called_for( array $data, array $meta ) {
		if ( isset( $data['fields'] ) ) {
			return in_array( 'HUBSPOT_FORM', (array) $data['fields'], true );
		}

		if ( isset( $data['new_status'] ) ) {
			return 'publish' === $data['new_status'] && ! self::read( $meta );
		}

		return true;
	}

	/**
	 * Whether the fields of the trigger's form were read, even none.
	 *
	 * @param array $meta The trigger's form and stored fields.
	 *
	 * @return bool
	 */
	private static function read( array $meta ) {
		$stored = is_string( $meta[ self::META ] ) ? json_decode( $meta[ self::META ], true ) : null;

		return is_array( $stored ) && ( $stored['form_id'] ?? null ) === HubSpot_Timed_Watch::form_id( $meta['HUBSPOT_FORM'] ) && is_array( $stored['fields'] ?? null );
	}
}
