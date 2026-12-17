<?php
declare(strict_types=1);
namespace Uncanny_Automator\App\Recipe_Builder\Node_Tests\Registry;

use Uncanny_Automator\App\Bridge\Automator_Node_Test_Provider_Bridge;
use Uncanny_Automator\App\Bridge\Node_Test_Provider_Bridge;
use Uncanny_Automator\App\Events\Dispatcher;
use Uncanny_Automator\App\Recipe_Builder\Node_Tests\Node_Test_Provider;

/**
 * Runtime registry of node-test providers (Block_Type_Registry pattern).
 *
 * Filled on demand. The first use, a question or a registration, fires `automator_node_tests_register`, so a
 * request that never asks (the front end, cron, webhooks) does nothing for node tests, and registrations still apply
 * in the order they are made. An item on the `Recipe\Action` or `Recipe\Trigger` base
 * names its own provider through `node_test_provider()`; the registry asks it when nothing is registered for that
 * identity, so no list of those items is kept. Catalog `has_tests` and the node-tests REST dispatch both answer
 * from this one lookup — no feed / complete.json involvement anywhere.
 */
final class Node_Tests_Registry {

	/**
	 * Providers keyed by "kind|integration_code|code" — either an
	 * instantiated Node_Test_Provider or a not-yet-instantiated class-string.
	 *
	 * @var array<string, Node_Test_Provider|class-string<Node_Test_Provider>>
	 */
	private static array $providers = array();

	/**
	 * Whether `automator_node_tests_register` has fired for this request.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * The providers items name for themselves.
	 *
	 * @var Node_Test_Provider_Bridge|null
	 */
	private static ?Node_Test_Provider_Bridge $declarations = null;

	/**
	 * Register one provider under its declared identity.
	 *
	 * Registering the same identity twice overwrites (last wins), and a
	 * registration replaces the provider an item names for itself — Pro or
	 * a third party replaces a provider this way if it ever needs to.
	 *
	 * @param Node_Test_Provider $provider The provider.
	 * @return void
	 */
	public static function register( Node_Test_Provider $provider ): void {
		self::register_providers();

		self::$providers[ self::key( $provider->kind(), $provider->integration_code(), $provider->code() ) ] = $provider;
	}

	/**
	 * Register a provider class-string under its declared identity, without
	 * instantiating it — the class autoloads and constructs lazily, on the
	 * first {@see self::provider_for()} lookup.
	 *
	 * The identity args must match, byte-exact, what the provider's own
	 * kind()/integration_code()/code() return once instantiated — a
	 * mismatch fails silently, the same as any wrong code (see
	 * Node_Test_Provider's docblock). They are required here, rather than
	 * derived by instantiating the class, so registration stays
	 * autoload-cold: boot never constructs a provider it doesn't need yet.
	 *
	 * @param string $provider_class   Node_Test_Provider implementation class-string.
	 * @param string $kind             item | block | block_modifier.
	 * @param string $integration_code Integration code ('' for blocks).
	 * @param string $code             Item/modifier code or block_type.
	 * @return void
	 */
	public static function register_class( string $provider_class, string $kind, string $integration_code, string $code ): void {
		self::register_providers();

		self::$providers[ self::key( $kind, $integration_code, $code ) ] = $provider_class;
	}

	/**
	 * The provider for an identity, or null.
	 *
	 * A class-string entry is instantiated on first lookup and the
	 * instance replaces the class-string in the map (memoized) so later
	 * lookups for the same identity return the same instance.
	 *
	 * @param string $kind             item | block | block_modifier.
	 * @param string $integration_code Integration code ('' for blocks).
	 * @param string $code             Item/modifier code or block_type.
	 * @return Node_Test_Provider|null
	 */
	public static function provider_for( string $kind, string $integration_code, string $code ): ?Node_Test_Provider {
		$entry = self::entry( $kind, $integration_code, $code );

		if ( null === $entry ) {
			return null;
		}

		if ( is_string( $entry ) ) {
			$entry = new $entry();

			self::$providers[ self::key( $kind, $integration_code, $code ) ] = $entry;
		}

		return $entry;
	}

	/**
	 * Whether the identity has a provider — the catalog's has_tests. Never
	 * instantiates a provider.
	 *
	 * @param string $kind             item | block | block_modifier.
	 * @param string $integration_code Integration code ('' for blocks).
	 * @param string $code             Item/modifier code or block_type.
	 * @return bool
	 */
	public static function has_tests( string $kind, string $integration_code, string $code ): bool {
		return null !== self::entry( $kind, $integration_code, $code );
	}

	/**
	 * Drop every registration and keep the registry empty: the registration
	 * hook does not fire again (test isolation). Items still name their own
	 * providers.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$providers  = array();
		self::$registered = true;
	}

	/**
	 * The registered provider or class-string for an identity; failing
	 * that, for an item, the provider class the item names for itself,
	 * kept for the rest of the request.
	 *
	 * @param string $kind             item | block | block_modifier.
	 * @param string $integration_code Integration code ('' for blocks).
	 * @param string $code             Item/modifier code or block_type.
	 * @return Node_Test_Provider|string|null
	 */
	private static function entry( string $kind, string $integration_code, string $code ) {
		self::register_providers();

		$provider_key = self::key( $kind, $integration_code, $code );

		if ( ! isset( self::$providers[ $provider_key ] ) && 'item' === $kind ) {
			$declared = self::declarations()->declared_provider( $integration_code, $code );

			if ( null !== $declared ) {
				self::$providers[ $provider_key ] = $declared;
			}
		}

		return self::$providers[ $provider_key ] ?? null;
	}

	/**
	 * Fire `automator_node_tests_register` once per request, on the
	 * registry's first use, so its listeners register before any answer or
	 * later registration. Listeners receive the registry class name and call
	 * register_class()/register() on it.
	 *
	 * @return void
	 */
	private static function register_providers(): void {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		Dispatcher::action( 'automator_node_tests_register', self::class );
	}

	/**
	 * The bridge that reads the provider an item names for itself.
	 *
	 * @return Node_Test_Provider_Bridge
	 */
	private static function declarations(): Node_Test_Provider_Bridge {
		return self::$declarations ??= new Automator_Node_Test_Provider_Bridge();
	}

	/**
	 * The composite lookup key.
	 *
	 * @param string $kind             Node kind.
	 * @param string $integration_code Integration code.
	 * @param string $code             Entity code.
	 * @return string
	 */
	private static function key( string $kind, string $integration_code, string $code ): string {
		return $kind . '|' . $integration_code . '|' . $code;
	}
}
