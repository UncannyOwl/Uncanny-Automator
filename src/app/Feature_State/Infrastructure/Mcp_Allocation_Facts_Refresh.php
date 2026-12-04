<?php
/**
 * MCP allocation-facts cache refresh.
 *
 * @package Uncanny_Automator
 * @since 7.5.1.1
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Infrastructure;

use Uncanny_Automator\App\Feature_State\Application\Can_Refresh_Frontend_Allocation;
use Uncanny_Automator\App\Feature_State\Application\Get_Allocation_Refresh_Need;
use Uncanny_Automator\App\Feature_State\Domain\Allocation_Observation_Lifetime;
use Uncanny_Automator\App\Feature_State\Ports\After_Response_Port;
use Uncanny_Automator\App\Feature_State\Ports\Last_Known_Feature_State_Store;
use Uncanny_Automator\App\Infrastructure\License\License_Manager;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Atomic_Option_Lock;

/**
 * Keeps the local allocation observation as new as the feature policy needs.
 *
 * A request is made only when a new observation could change what the site
 * shows. When something stored can already answer the page, the request runs
 * after the page has been sent; the page waits for it only when nothing can.
 */
final class Mcp_Allocation_Facts_Refresh {

	public const FAILURE_TRANSIENT = 'automator_llm_allocation_facts_failed';
	public const LOCK_OPTION       = 'automator_llm_allocation_facts_refresh_lock';
	/**
	 * How long a stored observation stays readable. It equals the longest
	 * lifetime the policy allows, so a row with full access is asked for again
	 * when its observation expires, and a row waiting for access keeps an older
	 * observation to answer the page while a new one is fetched.
	 */
	public const RETENTION_DURATION = Allocation_Observation_Lifetime::SETTLED_SECONDS;
	public const FAILURE_DURATION   = MINUTE_IN_SECONDS;
	public const LOCK_DURATION      = 30;

	/**
	 * What a check that a person asked for ended in.
	 */
	public const CHECK_STORED = 'stored';

	/**
	 * The service answered and the answer was stored, but the feature policy
	 * cannot decide from it. The menus do not follow this answer.
	 */
	public const CHECK_STORED_UNRESOLVED = 'stored_unresolved';
	public const CHECK_NOT_NEEDED        = 'not_needed';
	public const CHECK_NO_LICENSE        = 'no_license';
	public const CHECK_BUSY              = 'busy';
	public const CHECK_FAILED            = 'failed';

	private License_Manager $licenses;
	private string $endpoint;
	private Can_Refresh_Frontend_Allocation $frontend_eligibility;
	private Get_Allocation_Refresh_Need $refresh_need;
	private Last_Known_Feature_State_Store $saved_states;
	private After_Response_Port $after_response;
	private bool $attempted                = false;
	private bool $scheduled_after_response = false;

	/**
	 * @param License_Manager                      $licenses             Automator license manager.
	 * @param string                               $base_url             MCP service base URL.
	 * @param Can_Refresh_Frontend_Allocation|null $frontend_eligibility Frontend request eligibility query.
	 * @param Get_Allocation_Refresh_Need|null     $refresh_need         Query for whether a new observation is due.
	 * @param Last_Known_Feature_State_Store|null  $saved_states         Saved feature states that can answer a page.
	 * @param After_Response_Port|null             $after_response       Runs work after the page has been sent.
	 */
	public function __construct(
		License_Manager $licenses,
		string $base_url,
		?Can_Refresh_Frontend_Allocation $frontend_eligibility = null,
		?Get_Allocation_Refresh_Need $refresh_need = null,
		?Last_Known_Feature_State_Store $saved_states = null,
		?After_Response_Port $after_response = null
	) {
		$this->licenses = $licenses;
		$this->endpoint = self::endpoint_url( $base_url );
		// Construction reads no request state. Every query below runs later, on
		// the hooks this class registers, after WordPress has resolved the page.
		$this->frontend_eligibility = $frontend_eligibility ?? new Can_Refresh_Frontend_Allocation(
			new WP_Frontend_Feature_Request_Adapter()
		);
		$observations               = new Mcp_Allocation_Facts_Reader( $licenses );
		$policy_states              = new Automator_Policy_State_Adapter( $licenses, $observations );
		$this->refresh_need         = $refresh_need ?? new Get_Allocation_Refresh_Need(
			$policy_states,
			$policy_states,
			$observations
		);
		$this->saved_states         = $saved_states ?? new WP_Last_Known_Feature_State_Store();
		$this->after_response       = $after_response ?? new WP_After_Response();
	}

	/**
	 * Build the request endpoint using the same rules as the diagnostic report.
	 *
	 * @param string $base_url MCP service base URL.
	 * @return string
	 */
	public static function endpoint_url( string $base_url ): string {
		$parts = wp_parse_url( $base_url );

		if (
			! is_array( $parts )
			|| empty( $parts['host'] )
			|| ! isset( $parts['scheme'] )
			|| ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
		) {
			throw new \InvalidArgumentException( 'The MCP allocation service URL is invalid.' );
		}

		return untrailingslashit( $base_url ) . '/api/credits/allocation-facts';
	}

	/**
	 * Register refresh work outside the policy query.
	 *
	 * @return void
	 */
	public function register(): void {
		// WordPress fires admin_menu before admin_init. Warm at priority 1 so Setup
		// Wizard and Page Builder policy checks at the default priority see the new
		// observation instead of memoizing the pre-existing fallback for the request.
		add_action( 'admin_menu', array( $this, 'refresh_if_needed' ), 1 );

		// Front-end admin-bar surfaces and the launcher REST callback do not pass
		// through admin_menu. Give each a request-lifecycle seam before it evaluates
		// the cache-only feature policy; anonymous traffic and unrelated REST routes
		// deliberately do not initiate allocation reads.
		add_action( 'wp', array( $this, 'refresh_frontend_if_needed' ), 1, 0 );
		add_filter( 'rest_dispatch_request', array( $this, 'refresh_launcher_rest_if_needed' ), 1, 2 );
		add_action( 'automator_daily_healthcheck', array( $this, 'refresh_on_schedule' ) );
	}

	/**
	 * Renew the observation once a day, away from any page a person is loading.
	 *
	 * A site that someone opens less than once a day would otherwise find its
	 * observation expired and make that page wait. A row that never reads an
	 * observation is still left alone.
	 *
	 * @since 8.1.2
	 *
	 * @return void
	 */
	public function refresh_on_schedule(): void {
		if ( Get_Allocation_Refresh_Need::NOT_NEEDED === $this->refresh_need->execute() ) {
			return;
		}

		$this->refresh();
	}

	/**
	 * Warm allocation facts only when this frontend request can use a control.
	 *
	 * @return void
	 */
	public function refresh_frontend_if_needed(): void {
		// Login alone does not justify remote work. Refuse unrelated visits before
		// refresh() consumes its attempt, while keeping all cache and retry checks.
		if ( ! $this->frontend_eligibility->execute() ) {
			return;
		}

		$this->refresh_if_needed();
	}

	/**
	 * Warm allocation facts immediately before the launcher REST callback.
	 *
	 * rest_dispatch_request runs after WordPress has authenticated the request and
	 * accepted its permission callback. Returning the incoming dispatch value
	 * unchanged preserves third-party short-circuits and normal REST dispatch.
	 *
	 * @param mixed            $dispatch_result Existing dispatch result, normally null.
	 * @param \WP_REST_Request $request         Matched REST request.
	 *
	 * @return mixed
	 */
	public function refresh_launcher_rest_if_needed( $dispatch_result, $request ) {
		if (
			null !== $dispatch_result
			|| ! $request instanceof \WP_REST_Request
			|| 1 !== preg_match( '#^/uap/v2/mcp/chat/launcher/\d+/?$#', $request->get_route() )
		) {
			return $dispatch_result;
		}

		$this->refresh_if_needed();

		return $dispatch_result;
	}

	/**
	 * Get a new observation when one is due, without making the page wait if
	 * something stored can already answer it.
	 *
	 * @return void
	 */
	public function refresh_if_needed(): void {
		if (
			wp_doing_ajax()
			|| $this->scheduled_after_response
			|| false !== get_transient( self::FAILURE_TRANSIENT )
		) {
			return;
		}

		$need = $this->refresh_need->execute();

		if ( ! Get_Allocation_Refresh_Need::is_due( $need ) ) {
			return;
		}

		if ( $this->page_can_be_answered_first( $need ) ) {
			$this->scheduled_after_response = true;
			// On a network, code that runs later in the request can leave another
			// site switched in. The work belongs to the site that asked for it.
			$site_id = get_current_blog_id();
			$this->after_response->run(
				function () use ( $site_id ): void {
					$this->refresh_for_site_while_still_due( $site_id );
				}
			);

			return;
		}

		// Nothing stored can answer this page: a first run, or a site nobody has
		// opened for a day. Waiting here is what stops the menus from being built
		// from the all-hidden fallback.
		$this->run( true );
	}

	/**
	 * Run the queued refresh for the site that queued it.
	 *
	 * @param int $site_id Site that was current when the refresh was queued.
	 *
	 * @return void
	 */
	private function refresh_for_site_while_still_due( int $site_id ): void {
		$switched = is_multisite() && get_current_blog_id() !== $site_id;

		if ( $switched ) {
			switch_to_blog( $site_id );
		}

		try {
			$this->run( true );
		} finally {
			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Check whether this page can be built now and the request sent afterwards.
	 *
	 * The page can be built when the feature policy has an answer without the
	 * new observation: the stored facts still resolve the site's row, or a
	 * saved feature state exists. Stored facts the policy cannot resolve do not
	 * count; that page would be built from the all-hidden fallback. The host
	 * must also be able to send the page first, or the visitor waits either way.
	 *
	 * @param string $need Answer from Get_Allocation_Refresh_Need, already due.
	 *
	 * @return bool
	 */
	private function page_can_be_answered_first( string $need ): bool {
		try {
			return $this->after_response->can_run()
				&& ( Get_Allocation_Refresh_Need::DUE === $need || null !== $this->saved_states->load() );
		} catch ( \Throwable $error ) {
			unset( $error );

			return false;
		}
	}

	/**
	 * Get and cache one current allocation observation.
	 *
	 * @return bool Whether a valid observation was cached.
	 */
	public function refresh(): bool {
		return $this->run( false );
	}

	/**
	 * Run the check a person asked for, now.
	 *
	 * The retry pause and the freshness rule keep page loads from repeating a
	 * request. Neither applies to a person who asked for one. The lease still
	 * does: two checks from this version never run side by side.
	 *
	 * @since 8.1.2
	 *
	 * @return string One of the CHECK_* outcomes.
	 */
	public function check_now(): string {
		if ( Get_Allocation_Refresh_Need::NOT_NEEDED === $this->refresh_need->execute() ) {
			return self::CHECK_NOT_NEEDED;
		}

		$license_key = trim( $this->licenses->get_key() );

		if ( '' === $license_key ) {
			return self::CHECK_NO_LICENSE;
		}

		$lease = $this->acquire_lease();

		if ( null === $lease ) {
			return self::CHECK_BUSY;
		}

		$this->attempted = true;

		try {
			delete_transient( self::FAILURE_TRANSIENT );

			if ( ! $this->request_and_cache( $license_key ) ) {
				return self::CHECK_FAILED;
			}

			// Stored is not the same as decided. A person is told the menus are up
			// to date only when the policy resolves a row from what was stored.
			return $this->refresh_need->row_is_resolved() ? self::CHECK_STORED : self::CHECK_STORED_UNRESOLVED;
		} catch ( \Throwable $error ) {
			unset( $error );
			$this->remember_failure();

			return self::CHECK_FAILED;
		} finally {
			$this->release_lease( $lease );
		}
	}

	/**
	 * Make at most one request in this PHP request.
	 *
	 * A page decides that a refresh is due some time before the request is sent,
	 * and several PHP workers can decide so at once. With $only_while_due, the
	 * worker that holds the lease checks again and leaves when another worker
	 * has already stored a new observation or started the retry pause.
	 *
	 * @param bool $only_while_due Whether to check the need again under the lease.
	 *
	 * @return bool Whether a valid observation is cached.
	 */
	private function run( bool $only_while_due ): bool {
		if ( $this->attempted ) {
			return false !== get_transient( Mcp_Allocation_Facts_Reader::TRANSIENT );
		}

		$this->attempted = true;
		$license_key     = trim( $this->licenses->get_key() );

		if ( '' === $license_key ) {
			return false;
		}

		// One worker at a time makes the request. If another request is already
		// warming the cache, this request keeps its pre-established feature state
		// fallback and lets that worker finish instead of adding another call.
		$lease = $this->acquire_lease();

		if ( null === $lease ) {
			return false;
		}

		try {
			if ( $only_while_due && ! $this->is_still_due() ) {
				return false !== get_transient( Mcp_Allocation_Facts_Reader::TRANSIENT );
			}

			return $this->request_and_cache( $license_key );
		} catch ( \Throwable $error ) {
			unset( $error );
			$this->remember_failure();

			return false;
		} finally {
			$this->release_lease( $lease );
		}
	}

	/**
	 * Check, under the lease, that no other worker has done this refresh.
	 *
	 * @return bool
	 */
	private function is_still_due(): bool {
		$this->drop_this_requests_copy_of_the_shared_state();

		return false === get_transient( self::FAILURE_TRANSIENT )
			&& Get_Allocation_Refresh_Need::is_due( $this->refresh_need->execute() );
	}

	/**
	 * Make the next reads of the observation and the retry marker come from
	 * what all PHP processes share.
	 *
	 * WordPress keeps a copy of every value a request has read, and of every
	 * option it found missing. A worker that decided to refresh would otherwise
	 * check its own copy under the lease and repeat a request that another
	 * worker has already finished or that just failed.
	 *
	 * @return void
	 */
	private function drop_this_requests_copy_of_the_shared_state(): void {
		$transients = array( Mcp_Allocation_Facts_Reader::TRANSIENT, self::FAILURE_TRANSIENT );

		if ( wp_using_ext_object_cache() ) {
			// A persistent object cache holds transients itself. The forced read
			// replaces this request's copy with the value in that cache.
			foreach ( $transients as $transient ) {
				wp_cache_get( $transient, 'transient', true );
			}

			return;
		}

		// Without one, a transient is two option rows. Both rows have an expiry,
		// so WordPress never autoloads them and `alloptions` does not hold them.
		foreach ( $transients as $transient ) {
			wp_cache_delete( '_transient_' . $transient, 'options' );
			wp_cache_delete( '_transient_timeout_' . $transient, 'options' );
		}

		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Request one observation while this worker owns the refresh lease.
	 *
	 * @param string $license_key Selected license credential.
	 *
	 * @return bool Whether a valid observation was cached.
	 */
	private function request_and_cache( string $license_key ): bool {

		$response = wp_remote_post(
			$this->endpoint,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode( array( 'license_key' => $license_key ) ),
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			$this->remember_failure();
			return false;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		try {
			Mcp_Allocation_Facts_Response::from_array( $decoded );
		} catch ( \UnexpectedValueException $error ) {
			unset( $error );
			$this->remember_failure();
			return false;
		}

		// The request can overlap a license activation, deactivation, or key
		// change. Do not publish a response for a credential that is no longer the
		// selected local identity. The next admin request can warm the new key.
		if ( ! hash_equals( $license_key, trim( $this->licenses->get_key() ) ) ) {
			return false;
		}

		$cached = array(
			'schema_version'   => Mcp_Allocation_Facts_Reader::SCHEMA_VERSION,
			'license_key_hash' => hash( 'sha256', $license_key ),
			'facts'            => $decoded,
			// This site's clock, not the service's observed_at: the age is compared
			// with time() here, and two clocks would add their difference to it.
			'fetched_at'       => time(),
		);
		$stored = set_transient(
			Mcp_Allocation_Facts_Reader::TRANSIENT,
			$cached,
			self::RETENTION_DURATION
		);

		// WordPress can return false for either a failed write or an unchanged value.
		// Verify the stored snapshot so this method answers its cache contract exactly.
		if ( ! $stored && get_transient( Mcp_Allocation_Facts_Reader::TRANSIENT ) !== $cached ) {
			$this->remember_failure();
			return false;
		}

		delete_transient( self::FAILURE_TRANSIENT );

		return true;
	}

	/**
	 * Whether a PHP worker holds the refresh lease right now.
	 *
	 * @since 8.1.2
	 *
	 * @return bool
	 */
	public static function is_lease_held(): bool {
		return self::lease_lock()->is_held( self::LOCK_OPTION );
	}

	/**
	 * Claim the short cross-request refresh lease, without waiting for it.
	 *
	 * The lease names its owner. A worker that finds an expired lease removes
	 * exactly the lease it read. Older workers read the same numeric expiry
	 * and honor it while requests from before the update finish.
	 *
	 * @return string|null The owner to give the lease back with, or null when another worker holds it.
	 */
	private function acquire_lease(): ?string {
		$owner = self::lease_lock()->acquire( self::LOCK_OPTION, self::LOCK_DURATION, 0 );

		return is_string( $owner ) ? $owner : null;
	}

	/**
	 * Give the lease back, if this worker still owns it.
	 *
	 * A worker that ran past LOCK_DURATION may find the lease taken by another
	 * worker. That lease is not this worker's to remove.
	 *
	 * @param string $owner Owner returned by acquire_lease().
	 *
	 * @return void
	 */
	private function release_lease( string $owner ): void {
		self::lease_lock()->release( self::LOCK_OPTION, $owner );
	}

	/**
	 * The lock the lease is taken through, in the format older versions read.
	 *
	 * Versions up to 8.1.1 stored the lease as a bare expiry time. During an
	 * update a worker on that code can be inside the request while a worker on
	 * this code starts. Keeping the stored value numeric lets each see the
	 * other's live lease and leave the request to it.
	 *
	 * This narrows the overlap during an update. It does not close it: 8.1.1
	 * replaces an expired lease by reading it, deleting it and adding its own,
	 * and a worker on this code can take the lease between that delete and add.
	 * Once no worker runs 8.1.1, only the atomic acquire in Atomic_Option_Lock
	 * takes the lease.
	 *
	 * @return Atomic_Option_Lock
	 */
	private static function lease_lock(): Atomic_Option_Lock {
		return new Atomic_Option_Lock( null, true );
	}

	/**
	 * Keep a short failure marker so admin requests do not retry in a loop.
	 *
	 * @return void
	 */
	private function remember_failure(): void {
		try {
			set_transient( self::FAILURE_TRANSIENT, true, self::FAILURE_DURATION );
		} catch ( \Throwable $error ) {
			// This marker is only retry suppression. A cache/filter failure must not
			// turn optional feature-state warming into a WordPress request failure.
			unset( $error );
		}
	}
}
