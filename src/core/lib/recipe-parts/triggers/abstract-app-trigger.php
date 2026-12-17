<?php
/**
 * Abstract App Trigger
 *
 * Extends the base Trigger class to provide clean access to app integration dependencies.
 * This eliminates the need for array_shift and manual property setting in extending classes.
 *
 * @package Uncanny_Automator\Recipe
 * @since 4.14
 */

namespace Uncanny_Automator\Recipe;

/**
 * Abstract App Trigger
 *
 * Provides clean access to app integration dependencies:
 * - $this->helpers - Access to the integration's helper methods
 * - $this->api - Access to the integration's API methods
 * - $this->webhooks - Access to the integration's webhook methods (if available)
 *
 * @package Uncanny_Automator\Recipe
 */
abstract class App_Trigger extends Trigger {

	/**
	 * Integration helpers instance.
	 *
	 * @var \Uncanny_Automator\App_Integrations\App_Helpers|null
	 */
	protected $helpers;

	/**
	 * Integration API instance.
	 *
	 * @var \Uncanny_Automator\App_Integrations\Api_Caller|null
	 */
	protected $api;

	/**
	 * Integration webhooks instance.
	 *
	 * @var \Uncanny_Automator\App_Integrations\App_Webhooks|null
	 */
	protected $webhooks;

	/**
	 * Whether this trigger needs the integration's "Enable triggers" switch on.
	 *
	 * @since 8.1.0
	 *
	 * @var bool
	 */
	private $requires_triggers_enabled = false;

	/**
	 * State that this trigger needs the integration's "Enable triggers" switch on. Called in setup_trigger().
	 *
	 * The trigger then has one setup step, answered by the integration's helpers.
	 *
	 * @since 8.1.0
	 *
	 * @return void
	 */
	protected function require_triggers_enabled(): void {
		$this->requires_triggers_enabled = true;
	}

	/**
	 * The key that makes a platform-delivered trigger run's credit charge count once: the platform's event id, which a
	 * redelivery repeats, then the recipe and the trigger. Null, so the charge goes without a key, when one of them is
	 * missing. The id is opaque, 64 lowercase hex characters; only its form is checked. Where the platform sends no id, a
	 * fanout may pass one of the same form that names the event on every delivery (Dropbox).
	 *
	 * An app trigger whose fanout passes the platform's event id returns this from charge_key().
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $event_id   The event id the fanout passed.
	 * @param mixed $recipe_id  The recipe.
	 * @param mixed $trigger_id The trigger.
	 *
	 * @return string|null
	 */
	public static function platform_event_charge_key( $event_id, $recipe_id, $trigger_id ): ?string {
		$recipe_id  = is_numeric( $recipe_id ) ? (int) $recipe_id : 0;
		$trigger_id = is_numeric( $trigger_id ) ? (int) $trigger_id : 0;

		if ( ! is_string( $event_id ) || 1 !== preg_match( '/\A[0-9a-f]{64}\z/', $event_id ) || 1 > $recipe_id || 1 > $trigger_id ) {
			return null;
		}

		return $event_id . ':' . $recipe_id . ':' . $trigger_id;
	}

	/**
	 * A run's tokens with the trigger's own field tokens in them: each field the trigger shows (options()) is a token
	 * that holds the recipe's saved choice as the builder shows it, its readable text, else its saved value. A value
	 * the event already gave that token is kept, so an "Any" field reports what the event carried.
	 *
	 * An app trigger's hydrate_tokens() returns its event tokens through this.
	 *
	 * @since 8.3.0
	 *
	 * @param mixed $completed_trigger The trigger that completed, with its saved fields in `meta`.
	 * @param array $tokens            The run's event tokens.
	 *
	 * @return array
	 */
	protected function with_field_tokens( $completed_trigger, array $tokens ): array {
		$meta = is_array( $completed_trigger['meta'] ?? null ) ? $completed_trigger['meta'] : array();

		foreach ( $this->field_option_codes() as $code ) {
			if ( isset( $tokens[ $code ] ) && is_scalar( $tokens[ $code ] ) && '' !== (string) $tokens[ $code ] ) {
				continue;
			}

			$tokens[ $code ] = self::field_token_value( $meta, $code );
		}

		return $tokens;
	}

	/**
	 * The option code of each field the trigger shows, in its order.
	 *
	 * @since 8.3.0
	 *
	 * @return string[]
	 */
	private function field_option_codes(): array {
		$codes = array();
		foreach ( (array) $this->options() as $field ) {
			if ( is_array( $field ) && is_string( $field['option_code'] ?? null ) && '' !== $field['option_code'] ) {
				$codes[] = $field['option_code'];
			}
		}

		return $codes;
	}

	/**
	 * One field's saved choice as the builder shows it: its readable text, else its saved value; several values are
	 * joined with commas.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $meta The trigger's saved fields.
	 * @param string $code The field's option code.
	 *
	 * @return string
	 */
	private static function field_token_value( array $meta, string $code ): string {
		$readable = $meta[ $code . '_readable' ] ?? null;
		if ( is_string( $readable ) && '' !== trim( $readable ) ) {
			return trim( $readable );
		}

		$value = $meta[ $code ] ?? '';
		if ( is_array( $value ) ) {
			return implode( ', ', array_filter( array_map( 'strval', array_filter( $value, 'is_scalar' ) ), 'strlen' ) );
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * The "Enable triggers" step, for a trigger that called require_triggers_enabled(). Its row is named after the
	 * integration's settings page, where the step is done.
	 *
	 * @since 8.1.0
	 *
	 * @return array The steps, each with its answer; empty when the trigger needs none.
	 */
	protected function setup_requirements(): array {
		if ( ! $this->requires_triggers_enabled ) {
			return array();
		}

		return array(
			array(
				'key'         => 'enable-triggers',
				'description' => sprintf(
					/* translators: %s: The app's name */
					esc_html_x( 'Enable triggers on the %s settings page.', 'Setup step description', 'uncanny-automator' ),
					$this->helpers->get_name()
				),
				'is_met'      => (bool) $this->helpers->triggers_enabled(),
			),
		);
	}

	/**
	 * Override the parent method to set all dependencies from the dependencies object.
	 * This provides clean access to helpers, api, and webhooks without manual property setting.
	 *
	 * @param array $dependencies Array of dependency objects.
	 * @return void
	 */
	protected function set_helpers_from_dependencies( $dependencies ) {
		if ( empty( $dependencies ) || ! isset( $dependencies[0] ) ) {
			return;
		}

		// Use existing available methods.
		$this->set_item_helpers( $dependencies[0] );
		$this->set_helpers( $this->item_helpers->helpers ?? null );

		// Set API if available.
		$this->set_api( $this->item_helpers->api ?? null );

		// Set webhooks if available (optional).
		$this->set_webhooks( $this->item_helpers->webhooks ?? null );
	}

	/**
	 * Set helpers.
	 *
	 * @param \Uncanny_Automator\App_Integrations\App_Helpers|null $helpers helpers instance.
	 * @return void
	 */
	protected function set_helpers( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * Set API helpers.
	 *
	 * @param \Uncanny_Automator\App_Integrations\Api_Caller|null $api API instance.
	 *
	 * @return void
	 */
	protected function set_api( $api ) {
		$this->api = $api;
	}

	/**
	 * Get the API instance.
	 *
	 * @return \Uncanny_Automator\App_Integrations\Api_Caller|null The API instance or null if not available
	 */
	protected function get_api() {
		return $this->api;
	}

	/**
	 * Set webhooks helpers.
	 *
	 * @param \Uncanny_Automator\App_Integrations\App_Webhooks|null $webhooks Webhooks instance.
	 *
	 * @return void
	 */
	protected function set_webhooks( $webhooks ) {
		$this->webhooks = $webhooks;
	}

	/**
	 * Get the webhooks instance.
	 *
	 * @return \Uncanny_Automator\App_Integrations\App_Webhooks|null The webhooks instance or null if not available
	 */
	protected function get_webhooks() {
		return $this->webhooks;
	}
}
