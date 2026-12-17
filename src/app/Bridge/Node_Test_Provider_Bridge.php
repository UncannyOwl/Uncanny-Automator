<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Bridge;

/**
 * Anti-corruption boundary for the node-test provider an action or trigger names for itself.
 *
 * Wraps `Automator()->get_action( $code )` and `Automator()->get_trigger( $code )`, reading the registered item
 * object's `node_test_provider()`, so the node-test registry learns which items offer tests from the items
 * themselves instead of a list.
 *
 * @since 8.3.0
 */
interface Node_Test_Provider_Bridge {

	/**
	 * The node-test provider the registered action or trigger names for itself.
	 *
	 * @param string $integration_code The integration the item belongs to.
	 * @param string $code             The action or trigger code.
	 *
	 * @return string|null The provider's class name, or null when no item of that integration and code is registered
	 *                     or it offers no tests.
	 */
	public function declared_provider( string $integration_code, string $code ): ?string;
}
