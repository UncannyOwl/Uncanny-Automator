<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Dispatch\Platform_Dispatch_Guard;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Http;

/**
 * Read or replace this connection's complete subscription intent.
 *
 * Platform_Http uses the shared license and site-signature injectors. The
 * platform owns input validation and canonicalization. The caller retains
 * its generation, sequence and complete set through an uncertain answer;
 * this client never allocates a new sequence, retries, or changes local rows.
 * No idempotency-cache header: a replay must read current platform state.
 *
 * Every write first asks Platform_Dispatch_Guard: a LOCAL site's write that
 * turns the intent on is answered there as the platform answers it
 * (`409 SITE_IS_LOCAL`) and never sent. A write that turns it off, and every
 * read, goes out.
 *
 * Dormant until a durable intent owner calls it. A known response observes
 * current intent; it is neither an acknowledgement of the requested state
 * nor evidence of a provider watch. In particular, replay may be superseded.
 *
 * @since 8.3.0
 */
final class Platform_Trigger_Intent_Api {

	/** @var object Platform_Http-compatible transport. */
	private $http;

	/** @var Platform_Dispatch_Guard Answers the writes a site never sends. */
	private $guard;

	/**
	 * @param object|null                  $http  Injectable transport.
	 * @param Platform_Dispatch_Guard|null $guard Answers the writes a site never sends; the site's when none is given.
	 */
	public function __construct( ?object $http = null, ?Platform_Dispatch_Guard $guard = null ) {
		$this->http  = $http ?? new Platform_Http();
		$this->guard = $guard ?? new Platform_Dispatch_Guard();
	}

	/**
	 * @param Connection $connection Current local connection.
	 * @param bool $include_targets Explicit configured observation; omission preserves the legacy response.
	 * @return Trigger_Intent_Result Current platform state or failure evidence.
	 */
	public function read( Connection $connection, bool $include_targets = false ): Trigger_Intent_Result {
		if ( ! $this->usable( $connection ) ) {
			return Trigger_Intent_Result::from_response( array() );
		}

		$proof = $this->proof( $connection );
		if ( $include_targets ) {
			$proof['include_targets'] = 1;
		}
		$query = http_build_query( $proof, '', '&', PHP_QUERY_RFC3986 );
		return Trigger_Intent_Result::from_response( (array) $this->http->get( $this->url( $connection ) . '?' . $query ), $include_targets );
	}

	/**
	 * @param Connection                         $connection   Current local connection.
	 * @param string                             $generation   Platform-issued generation, retained by the caller.
	 * @param int                                $sequence     Persisted positive client sequence, at most 9007199254740991.
	 * @param bool                               $enabled      Desired ingress switch.
	 * @param list<array<string, string>>         $subscriptions Complete desired tuple set; empty when disabled.
	 * @return Trigger_Intent_Result Current state; the caller must reconcile its generation/sequence and superseded flag.
	 */
	public function write( Connection $connection, string $generation, int $sequence, bool $enabled, array $subscriptions ): Trigger_Intent_Result {
		return $this->replace( $connection, $generation, $sequence, $enabled, $subscriptions, false );
	}

	/**
	 * Send captured configured intent even when discovery has since become unavailable.
	 *
	 * @param Connection $connection Current binding proof.
	 * @param string $generation Captured server fence.
	 * @param int $sequence Persisted operation sequence.
	 * @param bool $enabled Captured desired switch.
	 * @param array $targets Canonical captured client-key/config/event entries.
	 * @return Trigger_Intent_Result
	 * @since 8.3.0
	 */
	public function write_configured( Connection $connection, string $generation, int $sequence, bool $enabled, array $targets ): Trigger_Intent_Result {
		return $this->replace( $connection, $generation, $sequence, $enabled, $targets, true );
	}
	/**
	 * Keep both wire forms on the same proof/signing boundary.
	 *
	 * @param Connection $connection The connection.
	 * @param string $generation The generation.
	 * @param int $sequence The sequence.
	 * @param bool $enabled Whether enabled.
	 * @param array $items The items.
	 * @param bool $configured Select the explicit configured wire form.
	 * @return Trigger_Intent_Result
	 */
	private function replace( Connection $connection, string $generation, int $sequence, bool $enabled, array $items, bool $configured ): Trigger_Intent_Result {
		if ( ! $this->usable( $connection ) ) {
			return Trigger_Intent_Result::from_response( array() );
		}

		$url    = $this->url( $connection );
		$body   = $this->proof( $connection ) + array(
			'generation'                                  => $generation,
			'client_sequence'                             => $sequence,
			'enabled'                                     => $enabled,
			( $configured ? 'targets' : 'subscriptions' ) => $items,
		);
		$answer = $this->guard->answer_trigger_intent_on_local_site( $url, $body ) ?? (array) $this->http->post( $url, $body );
		return Trigger_Intent_Result::from_response( $answer, $configured );
	}

	/**
	 * @param Connection $connection Current local connection.
	 * @return bool Whether signed connection authority is available.
	 */
	private function usable( Connection $connection ): bool {
		return $connection->is_active()
			&& Connection::PLATFORM_VERSION_V3 === $connection->platform_version()
			&& '' !== $connection->connection_id()
			&& '' !== $connection->integration()
			&& '' !== (string) $connection->connection_signature();
	}

	/**
	 * @param Connection $connection The same connection used in the route.
	 * @return array<string, string|null> Opaque binding proof, never caller-overridable intent fields.
	 */
	private function proof( Connection $connection ): array {
		return array(
			'integration'          => $connection->integration(),
			'connection_id'        => $connection->connection_id(),
			'connection_signature' => $connection->connection_signature(),
		);
	}

	/**
	 * @param Connection $connection Route owner.
	 * @return string Fully-qualified platform URL.
	 */
	private function url( Connection $connection ): string {
		$base = defined( 'AUTOMATOR_API_URL' ) ? rtrim( (string) AUTOMATOR_API_URL, '/' ) : 'https://api.automatorplugin.com';
		return $base . AUTOMATOR_PLATFORM_API_PATH . '/connections/' . rawurlencode( $connection->connection_id() ) . '/trigger-intent';
	}
}
