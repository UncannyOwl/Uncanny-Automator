<?php
namespace Uncanny_Automator\Services\Recipe\Action\Token;

/**
 * Class Readable_Field_Values
 *
 * Shows the names the recipe builder saved with an integration's action fields in
 * those fields' tokens. A later step reads an action's field token,
 * `{{ACTION_FIELD:{action_id}:{CODE}:{field}}}`, from the fields the run recorded
 * for the action (Parser), and a select records its value: an ID or a code. For
 * the actions of an integration that opts in, a field the builder saved a name
 * for (`{field}_readable`) reads as that name instead. A field without a name
 * reads as before, and so does a select set to a custom value, whose value is
 * the custom one. Other integrations' actions are not changed.
 *
 * An integration opts in from its load_shared_hooks(), which a targeted run calls
 * and load() calls first: `( new Readable_Field_Values( 'CODE' ) )->register_hooks();`.
 *
 * @since 8.3.0
 */
class Readable_Field_Values {

	/**
	 * The integration whose actions' field tokens read as names.
	 *
	 * @var string
	 */
	private $integration;

	/**
	 * @param string $integration The integration's code.
	 */
	public function __construct( $integration ) {
		$this->integration = (string) $integration;
	}

	/**
	 * Read the integration's action fields by name when the parser resolves a
	 * field token. Priority 20: after Pro's loops (10) swap in the fields of the
	 * loop's own run.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_filter( 'automator_action_tokens_field_token_value', array( $this, 'readable_rows' ), 20, 1 );
	}

	/**
	 * The fields an action's run recorded, each field the builder saved a name for
	 * holding that name. Callback to `automator_action_tokens_field_token_value`.
	 *
	 * @param mixed $rows The recorded fields: objects with `meta_key` and `meta_value`.
	 *
	 * @return mixed
	 */
	public function readable_rows( $rows ) {

		if ( ! is_array( $rows ) ) {
			return $rows;
		}

		$values = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) && isset( $row->meta_key ) && is_string( $row->meta_key ) ) {
				$values[ $row->meta_key ] = $row->meta_value ?? null;
			}
		}

		$integration = $values['integration'] ?? '';

		if ( '' === $this->integration || $integration !== $this->integration ) {
			return $rows;
		}

		foreach ( $rows as $index => $row ) {
			$field = is_object( $row ) && isset( $row->meta_key ) && is_string( $row->meta_key ) ? $row->meta_key : '';
			$name  = $values[ $field . '_readable' ] ?? null;

			if ( '' === $field || ! is_string( $name ) || '' === $name || 'automator_custom_value' === ( $row->meta_value ?? null ) ) {
				continue;
			}

			$readable             = clone $row;
			$readable->meta_value = $name;
			$rows[ $index ]       = $readable;
		}

		return $rows;
	}
}
