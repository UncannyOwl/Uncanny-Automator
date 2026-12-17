<?php
/**
 * Google Forms Trigger Targets
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities\Trigger_Target_Limits;

/**
 * The complete list of forms this site asks the platform to watch, built from
 * every live Google Forms trigger on a form of the connected Google account
 * (Google_Forms_App_Helpers::trigger_form_ids(): picked on the settings page
 * or made by a step): one configured target a form,
 * `{"schema_version": 1, "form_id"}` with the events its live triggers read,
 * in byte order (`form.changed`, `response.submitted`, `response.updated`;
 * Automator-Platform `Triggers/FormsTargetPolicy.php`: one target names as many
 * of them as its recipes use). Two recipes on one form are one target. Each
 * recipe then runs only for its own form and event. A trigger on any other
 * form, such as one a previous account picked, is left out, and its watched
 * form says to pick it.
 *
 * @since 8.3.0
 */
final class Google_Forms_Trigger_Targets {

	/** The event each Google Forms trigger reads, by its code. */
	const TRIGGER_EVENTS = array(
		'GOOGLE_FORMS_RESPONSE_RECEIVED' => 'response.submitted',
		'GOOGLE_FORMS_RESPONSE_UPDATED'  => 'response.updated',
		'GOOGLE_FORMS_FORM_CHANGED'      => 'form.changed',
	);

	/** @var callable( string ): void */
	private $log;

	/** @var callable(): array<string, true> */
	private $listed;

	/**
	 * @param callable|null $log    Receives one line for each form or group of forms left out.
	 * @param callable|null $listed Returns the connected account's forms, by id.
	 */
	public function __construct( $log = null, $listed = null ) {
		$this->log    = $log ?? static function ( $message ) {
			automator_log( $message, 'Google_Forms_Trigger_Targets', true );
		};
		$this->listed = $listed ?? static function () {
			return ( new Google_Forms_App_Helpers( Google_Forms_Integration::get_config() ) )->trigger_form_ids();
		};
	}

	/**
	 * The complete target list from the live recipes.
	 *
	 * @return array
	 */
	public function collect() {
		return $this->build( $this->live_recipes() );
	}

	/**
	 * The target list for recipes as recipes_from_trigger_code() returns them,
	 * by trigger code, sorted by client_target_key, so the same triggers give the
	 * same list in any order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array
	 */
	public function build( array $recipes_by_code ) {
		$set = $this->complete_set( $this->watched( $recipes_by_code ), $this->events( $recipes_by_code ) );
		foreach ( $set['left_out'] as $line ) {
			( $this->log )( $line );
		}

		return $set['targets'];
	}

	/**
	 * Each form of the live recipes, by client_target_key.
	 *
	 * @return array<string, array{name: string, form: string, recipes: int[], over_limit: bool, refused: bool, not_picked: bool}>
	 */
	public function collect_forms() {
		return $this->forms( $this->live_recipes() );
	}

	/**
	 * Each form of the same recipes, by client_target_key and sorted as build()
	 * sorts: its name, the one the builder saved with a trigger (its id when it
	 * saved none); `over_limit` for a form the list leaves out because the set
	 * already holds as many events as the platform takes; `refused` for a form
	 * whose id the platform does not take; `not_picked` for a form the
	 * connected account has not picked. Neither of the last two holds room in
	 * the set. Each also holds `form`, its id, and `recipes`, the ids of the live
	 * recipes with a trigger on it. Nothing is logged: build() logs what it leaves out.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, array{name: string, form: string, recipes: int[], over_limit: bool, refused: bool, not_picked: bool}>
	 */
	public function forms( array $recipes_by_code ) {
		$watched    = $this->watched( $recipes_by_code );
		$recipes    = $this->recipes( $recipes_by_code );
		$set        = $this->complete_set( $watched, $this->events( $recipes_by_code ) );
		$over_limit = array_flip( $set['over_limit'] );
		$refused    = array_flip( $set['refused'] );
		$not_picked = array_flip( $set['not_picked'] );

		$forms = array();
		foreach ( $watched as $form_id => $name ) {
			$key           = $this->client_target_key( (string) $form_id );
			$forms[ $key ] = array(
				'name'       => $name,
				'form'       => (string) $form_id,
				'recipes'    => $recipes[ (string) $form_id ] ?? array(),
				'over_limit' => isset( $over_limit[ $key ] ),
				'refused'    => isset( $refused[ $key ] ),
				'not_picked' => isset( $not_picked[ $key ] ),
			);
		}
		ksort( $forms, SORT_STRING );

		return $forms;
	}

	/**
	 * The names the builder saved with the live triggers.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, string> Name by form id.
	 */
	public function collect_names() {
		return $this->names( $this->live_recipes() );
	}

	/**
	 * The names the builder saved with the same recipes' triggers, by form id. A form saved with no name is left out.
	 *
	 * @since 8.3.0
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, string> Name by form id.
	 */
	public function names( array $recipes_by_code ) {
		$names = array();
		foreach ( $this->watched( $recipes_by_code ) as $form_id => $name ) {
			if ( (string) $form_id !== $name ) {
				$names[ (string) $form_id ] = $name;
			}
		}

		return $names;
	}

	/**
	 * The live recipes of each Google Forms trigger, by its code.
	 *
	 * @return array
	 */
	private function live_recipes() {
		$recipes = array();
		foreach ( array_keys( self::TRIGGER_EVENTS ) as $code ) {
			$recipes[ $code ] = Automator()->get->recipes_from_trigger_code( $code );
		}

		return $recipes;
	}

	/**
	 * Each live trigger that names a form: its form id, its event, the name the
	 * builder saved with it and its recipe's id. A trigger with no form is left out.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<int, array{form: string, event: string, name: string, recipe: int}>
	 */
	private function triggers( array $recipes_by_code ) {
		$triggers = array();
		foreach ( self::TRIGGER_EVENTS as $code => $event ) {
			foreach ( (array) ( $recipes_by_code[ $code ] ?? array() ) as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					$meta    = isset( $trigger['meta'] ) && is_array( $trigger['meta'] ) ? $trigger['meta'] : array();
					$form_id = isset( $meta['FORM'] ) && is_string( $meta['FORM'] ) ? $meta['FORM'] : '';
					if ( '' === $form_id ) {
						continue;
					}

					$triggers[] = array(
						'form'   => $form_id,
						'event'  => $event,
						'name'   => isset( $meta['FORM_readable'] ) && is_string( $meta['FORM_readable'] ) ? $meta['FORM_readable'] : '',
						'recipe' => absint( $recipe['ID'] ?? 0 ),
					);
				}
			}
		}

		return $triggers;
	}

	/**
	 * The forms the live triggers name, each with its name.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, string> Name by form id.
	 */
	private function watched( array $recipes_by_code ) {
		$forms = array();
		foreach ( $this->triggers( $recipes_by_code ) as $trigger ) {
			$form_id = $trigger['form'];
			if ( ! isset( $forms[ $form_id ] ) || $forms[ $form_id ] === $form_id ) {
				$forms[ $form_id ] = '' !== $trigger['name'] ? $trigger['name'] : $form_id;
			}
		}

		return $forms;
	}

	/**
	 * The events the live triggers read on each form, by form id, each once in byte order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, string[]>
	 */
	private function events( array $recipes_by_code ) {
		$events = array();
		foreach ( $this->triggers( $recipes_by_code ) as $trigger ) {
			$events[ $trigger['form'] ][ $trigger['event'] ] = $trigger['event'];
		}

		foreach ( $events as $form_id => $types ) {
			$types = array_values( $types );
			sort( $types, SORT_STRING );
			$events[ $form_id ] = $types;
		}

		return $events;
	}

	/**
	 * The live recipes with a trigger on each form, by form id, each recipe once in ascending order.
	 *
	 * @param array $recipes_by_code Live recipes, keyed by trigger code.
	 *
	 * @return array<string, int[]>
	 */
	private function recipes( array $recipes_by_code ) {
		$recipes = array();
		foreach ( $this->triggers( $recipes_by_code ) as $trigger ) {
			if ( 0 < $trigger['recipe'] ) {
				$recipes[ $trigger['form'] ][ $trigger['recipe'] ] = $trigger['recipe'];
			}
		}

		foreach ( $recipes as $form_id => $ids ) {
			$ids = array_values( $ids );
			sort( $ids, SORT_NUMERIC );
			$recipes[ $form_id ] = $ids;
		}

		return $recipes;
	}

	/**
	 * The complete set the forms make: the targets, sorted and within the
	 * platform's bounds; the keys of the forms past the per-site limit; the keys
	 * of the forms whose id the platform does not take, and of the forms the
	 * connected account has not picked; and one line for each form or group of
	 * forms left out, for the log. A refused or unpicked form holds no room.
	 *
	 * @param array<string, string>   $watched Name by form id.
	 * @param array<string, string[]> $events  The events read on each form, by form id.
	 *
	 * @return array{targets: array, over_limit: string[], refused: string[], not_picked: string[], left_out: string[]}
	 */
	private function complete_set( array $watched, array $events ) {
		$listed     = (array) ( $this->listed )();
		$targets    = array();
		$refused    = array();
		$not_picked = array();
		$left_out   = array();
		foreach ( array_keys( $watched ) as $form_id ) {
			$form_id = (string) $form_id;
			$key     = $this->client_target_key( $form_id );
			if ( ! self::is_form_id( $form_id ) ) {
				$refused[]  = $key;
				$left_out[] = sprintf( 'Google Forms target for a form left out: its form ID is not one the platform takes (%d characters).', strlen( $form_id ) );
				continue;
			}
			if ( ! isset( $listed[ $form_id ] ) ) {
				$not_picked[] = $key;
				$left_out[]   = sprintf( 'Google Forms target for form %s left out: the connected Google account has not picked it.', $form_id );
				continue;
			}
			// In the order the journal keeps and sends a target.
			$targets[ $key ] = array(
				'client_target_key' => $key,
				'configuration'     => array(
					'schema_version' => 1,
					'form_id'        => $form_id,
				),
				'event_types'       => $events[ $form_id ],
			);
		}
		ksort( $targets, SORT_STRING );

		$set               = ( new Trigger_Target_Limits( 'google_forms' ) )->keep( array_values( $targets ), 'Google Forms' );
		$set['refused']    = $refused;
		$set['not_picked'] = $not_picked;
		$set['left_out']   = array_merge( $left_out, $set['left_out'] );

		return $set;
	}

	/**
	 * Whether the platform takes a form id: 1 to 128 of `[A-Za-z0-9_-]`, the
	 * bound its intake reads a notice's form id to.
	 *
	 * @param string $form_id A form id.
	 *
	 * @return bool
	 */
	public static function is_form_id( $form_id ) {
		return is_string( $form_id ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/', $form_id );
	}

	/**
	 * A target's key: `gf1-` and 40 hex characters of a hash of its form.
	 *
	 * @param string $form_id The form.
	 *
	 * @return string
	 */
	private function client_target_key( $form_id ) {
		return 'gf1-' . substr( hash( 'sha256', (string) wp_json_encode( array( $form_id ) ) ), 0, 40 );
	}
}
