<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Http;

/**
 * Asks a `/v3` read route a question that runs as a background action, and
 * waits for the answer within the request, for a caller that cannot wait for
 * a callback (a recipe field's check, a save).
 *
 * The POST carries the connection's proof (`connection_id`,
 * `connection_signature`) and the async pair `X-Automator-Async: 1` with a
 * fresh `X-Automator-Idempotency-Key`; Platform_Http's injectors sign it and
 * add the license. The platform answers in the request (200: it ran the
 * route in the request, which it does when a precondition of the background
 * path is missing, or answered from its own cache), or accepts a job (202 and
 * `job_id`). A job is then read at `GET /app/v1/jobs/{id}` once a second until
 * it completes, fails or is gone.
 *
 * The whole read, POST included, ends by a deadline set when it starts: the
 * caller's budget. The POST may take all of it, and each read of the job only
 * what is left, so no request runs past the deadline (a host that stops PHP
 * at 30 seconds, and a save that does other work, keep their time). A job
 * still open at the deadline, or a POST the budget cut off, is no answer.
 *
 * Nothing here retries a POST, schedules work or stores the answer, and the
 * job's completion callback finds no job this site recorded
 * (Background_Job_Completion_Subscriber ignores it). Background actions of
 * recipes go through the action framework, never through here.
 *
 * @since 8.3.0
 */
final class Platform_Background_Read {

	/** Seconds between two reads of an open job. */
	private const POLL_SECONDS = 1;

	/** @var object Platform_Http-compatible transport: get( $url, $headers, $timeout ), post( $url, $body, $headers, $timeout ). */
	private $http;

	/** @var callable( int ): void */
	private $sleep;

	/** @var callable(): int */
	private $clock;

	/** @var callable(): string */
	private $key;

	/**
	 * @param object|null   $http  Injectable transport.
	 * @param callable|null $sleep Waits the given seconds.
	 * @param callable|null $clock Returns the current Unix time.
	 * @param callable|null $key   Returns a fresh idempotency key.
	 */
	public function __construct( ?object $http = null, ?callable $sleep = null, ?callable $clock = null, ?callable $key = null ) {
		$this->http  = $http ?? new Platform_Http();
		$this->sleep = $sleep ?? static function ( int $seconds ): void {
			sleep( $seconds );
		};
		$this->clock = $clock ?? static function (): int {
			return time();
		};
		$this->key   = $key ?? static function (): string {
			return wp_generate_uuid4();
		};
	}

	/**
	 * @param Connection           $connection     The connection the read is made with.
	 * @param string               $route          The `/v3` route below the version, such as `google-sheets/check-key`.
	 * @param array<string, mixed> $body           The route's own fields.
	 * @param int                  $budget_seconds The whole read, POST included, ends by this many seconds after it starts.
	 * @return Background_Read_Result
	 * @throws \InvalidArgumentException When the route is not a `/v3` path.
	 */
	public function read( Connection $connection, string $route, array $body, int $budget_seconds ): Background_Read_Result {
		if ( 1 !== preg_match( '#\A[a-z0-9-]+(?:/[a-z0-9-]+)*\z#', $route ) ) {
			throw new \InvalidArgumentException( 'A background read names a /v3 route.' );
		}
		$deadline = ( $this->clock )() + max( 0, $budget_seconds );
		if ( ! $this->usable( $connection ) || 1 > $this->left( $deadline ) ) {
			return Background_Read_Result::unreachable();
		}

		$answer = (array) $this->http->post(
			$this->base() . '/v3/' . $route,
			$body + array(
				'connection_id'        => $connection->connection_id(),
				'connection_signature' => (string) $connection->connection_signature(),
			),
			array(
				'X-Automator-Async'           => '1',
				'X-Automator-Idempotency-Key' => ( $this->key )(),
			),
			$this->left( $deadline )
		);

		$status = $this->status( $answer );
		if ( 202 === $status && is_string( $answer['job_id'] ?? null ) && 1 === preg_match( '/\A[A-Za-z0-9_-]{1,64}\z/', $answer['job_id'] ) ) {
			return $this->wait_for( $answer['job_id'], $deadline );
		}

		return $this->envelope( $answer, $status );
	}

	/**
	 * Read the job once a second until it settles or the deadline passes. A read
	 * that gets no answer, or an open job, is read again while there is time;
	 * each read may take only what is left, and none starts at the deadline.
	 *
	 * @param string $job_id   The accepted job.
	 * @param int    $deadline When the read ends.
	 * @return Background_Read_Result
	 */
	private function wait_for( string $job_id, int $deadline ): Background_Read_Result {
		while ( 0 < $this->left( $deadline ) ) {
			( $this->sleep )( min( self::POLL_SECONDS, $this->left( $deadline ) ) );
			if ( 1 > $this->left( $deadline ) ) {
				break;
			}

			$job    = (array) $this->http->get( $this->base() . AUTOMATOR_PLATFORM_API_PATH . '/jobs/' . rawurlencode( $job_id ), array(), $this->left( $deadline ) );
			$status = $job['status'] ?? null;

			if ( 'completed' === $status ) {
				$result = is_array( $job['result'] ?? null ) ? $job['result'] : array();
				return $this->envelope( $result, $this->status( $result ) );
			}
			if ( 'failed' === $status || 404 === $this->status( $job ) ) {
				return Background_Read_Result::failed( $this->status( $job ), $this->error_type( $job ) );
			}
		}

		return Background_Read_Result::pending();
	}

	/**
	 * A route's own answer, from the request or from a completed job: its data
	 * when it succeeded, else what refused it.
	 *
	 * @param array<string, mixed> $envelope The platform's envelope.
	 * @param int                  $status   Its status.
	 * @return Background_Read_Result
	 */
	private function envelope( array $envelope, int $status ): Background_Read_Result {
		if ( 0 === $status ) {
			return Background_Read_Result::unreachable();
		}
		if ( 200 <= $status && 300 > $status && 202 !== $status && is_array( $envelope['data'] ?? null ) && ! isset( $envelope['data']['error'] ) ) {
			return Background_Read_Result::answered( $envelope['data'] );
		}

		$retry = $envelope['retryAfter'] ?? 0;

		return Background_Read_Result::failed( $status, $this->error_type( $envelope ), is_int( $retry ) ? $retry : 0 );
	}

	/**
	 * @param int $deadline When the read ends.
	 * @return int Whole seconds left before it, 0 when none.
	 */
	private function left( int $deadline ): int {
		return max( 0, $deadline - ( $this->clock )() );
	}

	/**
	 * @param array<string, mixed> $envelope An envelope.
	 * @return int Its status, 0 when it has none.
	 */
	private function status( array $envelope ): int {
		return isset( $envelope['statusCode'] ) && is_int( $envelope['statusCode'] ) ? $envelope['statusCode'] : 0;
	}

	/**
	 * @param array<string, mixed> $envelope An envelope.
	 * @return string Its typed error, '' when it has none.
	 */
	private function error_type( array $envelope ): string {
		$type = $envelope['error']['type'] ?? $envelope['data']['error']['type'] ?? '';
		return is_string( $type ) ? $type : '';
	}

	/**
	 * @param Connection $connection The connection.
	 * @return bool Whether it can sign a /v3 request.
	 */
	private function usable( Connection $connection ): bool {
		return $connection->is_active()
			&& Connection::PLATFORM_VERSION_V3 === $connection->platform_version()
			&& '' !== $connection->connection_id()
			&& '' !== (string) $connection->connection_signature();
	}

	/** @return string The platform's address, without a trailing slash. */
	private function base(): string {
		return defined( 'AUTOMATOR_API_URL' ) ? rtrim( (string) AUTOMATOR_API_URL, '/' ) : 'https://api.automatorplugin.com';
	}
}
