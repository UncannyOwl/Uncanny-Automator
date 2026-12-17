<?php
declare(strict_types=1);
namespace Uncanny_Automator\App\Recipe_Builder\Node_Tests;

use Uncanny_Automator\App\Recipe_Builder\Node_Tests\Providers\Send_Email_Tests_Provider;
use Uncanny_Automator\App\Recipe_Builder\Node_Tests\Registry\Node_Tests_Registry;
use Uncanny_Automator\App\Recipe_Builder\Node_Tests\Services\Node_Test_Run_Store;

/**
 * Wires node tests into WordPress. Actions and triggers on the
 * `Recipe\Action` / `Recipe\Trigger` bases name their own provider
 * (`node_test_provider()`), so the registry needs no list of them. Free
 * registers the one provider for an item that cannot name its own, the
 * legacy Send email action, through the same `automator_node_tests_register`
 * extension surface third parties use. The registry fires that hook the
 * first time it is asked.
 */
final class Node_Tests_Bootstrap {

	/**
	 * Subscribe Free's registration to the extension hook, and the
	 * write-time invalidation listener (spec Stage 3).
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'automator_node_tests_register', array( self::class, 'register_free_providers' ) );

		// The update paths (item/block/block_modifier stores) fire this once
		// a save actually changes a field value (Rule 2's bootstrap
		// exception). Clearing the run store is the only listener — no
		// value comparison happens here, the paths already did it.
		add_action( 'automator_node_fields_changed', array( self::class, 'invalidate_node_tests' ), 10, 2 );
	}

	/**
	 * Register the provider for EMAILS/SENDEMAIL, a legacy action on the
	 * `Recipe\Actions` trait that cannot name its own, lazily as a
	 * class-string (autoload-cold). It moves to the action itself once that
	 * action is on the `Recipe\Action` base.
	 *
	 * @return void
	 */
	public static function register_free_providers(): void {
		Node_Tests_Registry::register_class( Send_Email_Tests_Provider::class, 'item', 'EMAILS', 'SENDEMAIL' );
	}

	/**
	 * Drop the node's stored runs and armed marker — a save just changed
	 * one of its field values, so any run on record executed against
	 * values that no longer exist.
	 *
	 * @param string $kind    item | block | block_modifier.
	 * @param int    $node_id Node post id.
	 * @return void
	 */
	public static function invalidate_node_tests( string $kind, int $node_id ): void {
		( new Node_Test_Run_Store() )->clear_all( $kind, array( 'id' => $node_id ) );
	}
}
