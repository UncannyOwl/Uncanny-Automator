<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Bridge;

use Uncanny_Automator\Recipe\Action;
use Uncanny_Automator\Recipe\Trigger;

/**
 * Default implementation of {@see Node_Test_Provider_Bridge}.
 *
 * Reads the object an action registers as its `execution_function`, or a trigger as its `validation_function`, when
 * that callback is an object and method. Only items on the `Recipe\Action` and `Recipe\Trigger` bases name a provider;
 * legacy items never do. On a request that loads only the integrations its recipes use, a trigger is registered as a
 * stub whose callback is a closure, so it names none there; only the recipe builder asks, and it loads every integration.
 *
 * @since 8.3.0
 */
final class Automator_Node_Test_Provider_Bridge implements Node_Test_Provider_Bridge {

	/**
	 * @inheritDoc
	 */
	public function declared_provider( string $integration_code, string $code ): ?string {

		$action = \Automator()->get_action( $code );

		if ( is_array( $action ) && ( $action['integration'] ?? '' ) === $integration_code ) {
			$item = $this->callback_object( $action['execution_function'] ?? null );

			return $item instanceof Action ? $item->node_test_provider() : null;
		}

		$trigger = \Automator()->get_trigger( $code );

		if ( is_array( $trigger ) && ( $trigger['integration'] ?? '' ) === $integration_code ) {
			$item = $this->callback_object( $trigger['validation_function'] ?? null );

			return $item instanceof Trigger ? $item->node_test_provider() : null;
		}

		return null;
	}

	/**
	 * The object of an object-and-method callback, or null for any other callback.
	 *
	 * @param mixed $callback The registered callback.
	 *
	 * @return object|null
	 */
	private function callback_object( $callback ) {
		return is_array( $callback ) && is_object( $callback[0] ?? null ) ? $callback[0] : null;
	}
}
