<?php
namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\App_Integrations\Automator_Platform\Caller;
use Exception;

/**
 * The caller of an app moving from `/v2` to `/v3`: each call goes where the
 * app's route says ({@see App_V3_Route_Helpers::route()}), to the app's `/v3`
 * endpoint on the site's platform connection or to its `/v2` endpoint with
 * the local token. The route is decided once per call; a call whose `/v3` body
 * differs from its `/v2` one pins that route ({@see self::request_on()}) and
 * builds that route's body, or the app shapes every `/v3` body in
 * {@see self::v3_body()}. On `/v3` every refusal is the shared caller's
 * (`Platform_Failure_Message`, R11); the app's own error check is `/v2` only.
 *
 * Every `/v3` call is timed on the gate's clock, and one that fails is
 * recorded for the gate that deletes the local token once `/v3` is proven
 * ({@see App_Local_Token_Retirement}); a write's time is kept for the action
 * that sent it ({@see App_V3_Route_Writes}).
 *
 * | The app supplies                  | What it is                                                    |
 * |-----------------------------------|---------------------------------------------------------------|
 * | `v2_endpoint()`, `v3_endpoint()`  | where its calls go on each route                              |
 * | `helpers_class()`                 | its helpers, which use App_V3_Route_Helpers                   |
 * | `check_for_v2_errors()`           | optional: its `/v2` error check (the shared one when not given) |
 * | `v3_body()`                       | optional: every `/v3` body as its route takes it              |
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
abstract class App_V3_Route_Caller extends Caller {

	/**
	 * The route the call being sent is pinned to; null while none is.
	 *
	 * @var bool|null
	 */
	private $pinned = null;

	/**
	 * The last `/v3` write: the action that sent it, when it went out and how
	 * long it took (milliseconds, on the gate's clock), and whether it was
	 * answered. Null when none is waiting to be read.
	 *
	 * @var array{owner: mixed, sent_ms: float, ms: int, answered: bool}|null
	 */
	private $v3_write = null;

	/**
	 * Where the calls go with the site's `/v2` token, for example `v2/google`.
	 *
	 * @return string
	 */
	abstract protected function v2_endpoint(): string;

	/**
	 * Where the calls go on the site's platform connection, for example `v3/google-sheets`.
	 *
	 * @return string
	 */
	abstract protected function v3_endpoint(): string;

	/**
	 * The app's helpers class. A caller built on other helpers keeps the `/v2` endpoint.
	 *
	 * @return string
	 */
	abstract protected function helpers_class(): string;

	/**
	 * Send a call where the route says.
	 *
	 * @param mixed $body        The body, or the single action string.
	 * @param mixed $action_data The action data, for the call that writes.
	 * @param array $args        Method arguments.
	 *
	 * @return array
	 * @throws Exception When the call fails.
	 */
	public function api_request( $body, $action_data = null, $args = array() ) {
		$v3 = $this->on_v3();
		$this->set_api_endpoint( $v3 ? $this->v3_endpoint() : $this->v2_endpoint() );

		if ( ! $v3 || ! $this->has_app_helpers() ) {
			return parent::api_request( $body, $action_data, $args );
		}

		$gate    = $this->helpers->local_token_retirement();
		$write   = is_array( $action_data ) && array() !== $action_data;
		$owner   = $this->owner_action;
		$sent_ms = $gate->now_ms();

		try {
			$response = parent::api_request( $this->v3_body( $body ), $action_data, $args );
		} catch ( \Throwable $error ) {
			$this->note_v3_call( $write, $owner, $sent_ms, false );
			throw $error;
		}

		$this->note_v3_call( $write, $owner, $sent_ms, true );

		return $response;
	}

	/**
	 * Whether the next call goes to `/v3`: the route pinned for the call being
	 * sent, else the route's rule. A caller built on other helpers than the
	 * app's keeps the `/v2` endpoint.
	 *
	 * @return bool
	 */
	public function on_v3() {
		return $this->pinned ?? ( $this->has_app_helpers() && $this->helpers->route()->uses_v3() );
	}

	/**
	 * Whether the call being sent goes to the app's `/v3` endpoint.
	 *
	 * @return bool
	 */
	public function endpoint_is_v3(): bool {
		return $this->v3_endpoint() === $this->get_api_endpoint();
	}

	/**
	 * Run calls on one route, whatever the route's rule says: the gate's read
	 * check reads each resource on `/v2` and on `/v3`.
	 *
	 * @param bool     $v3   Whether the calls go to `/v3`.
	 * @param callable $call Receives this caller and returns what it read.
	 *
	 * @return mixed What `$call` returns.
	 * @throws Exception When a call fails.
	 */
	public function on_route( $v3, callable $call ) {
		$previous     = $this->pinned;
		$this->pinned = (bool) $v3;

		try {
			return $call( $this );
		} finally {
			$this->pinned = $previous;
		}
	}

	/**
	 * Send a call on the route already decided.
	 *
	 * @param bool  $v3          Whether it goes to `/v3`.
	 * @param mixed $body        The body, or the single action string.
	 * @param mixed $action_data The action data, for the call that writes.
	 * @param array $args        Method arguments.
	 *
	 * @return array
	 * @throws Exception When the call fails.
	 */
	protected function request_on( $v3, $body, $action_data = null, $args = array() ) {
		return $this->on_route(
			$v3,
			function () use ( $body, $action_data, $args ) {
				return $this->api_request( $body, $action_data, $args );
			}
		);
	}

	/**
	 * The last `/v3` write `$owner` sent, if it is still waiting to be read.
	 *
	 * @param mixed $owner The action that sent it.
	 * @param bool  $take  Forget it once read.
	 *
	 * @return array{sent_ms: float, ms: int, answered: bool}|null
	 */
	public function last_v3_write( $owner, $take = false ) {
		$write = $this->v3_write;

		if ( null === $write || $write['owner'] !== $owner ) {
			return null;
		}

		if ( $take ) {
			$this->v3_write = null;
		}

		unset( $write['owner'] );

		return $write;
	}

	/**
	 * On `/v3` the shared caller tells the refusal, with no wording of the
	 * app's own (R11); on `/v2` the app's check.
	 *
	 * @param array $response The response.
	 * @param array $args     The arguments.
	 *
	 * @return void
	 * @throws Exception When the response is not a success.
	 */
	public function check_for_errors( $response, $args = array() ) {

		if ( $this->endpoint_is_v3() ) {
			parent::check_for_errors( $response, $args );
			return;
		}

		$this->check_for_v2_errors( $response, $args );
	}

	/**
	 * The app's error check of a `/v2` answer: the shared one unless the app words its own.
	 *
	 * @param array $response The response.
	 * @param array $args     The arguments.
	 *
	 * @return void
	 * @throws Exception When the response is not a success.
	 */
	protected function check_for_v2_errors( $response, $args ) {
		parent::check_for_errors( $response, $args );
	}

	/**
	 * The body as the app's `/v3` route takes it; as it is unless the app shapes it.
	 *
	 * @param mixed $body The body, or the single action string.
	 *
	 * @return mixed
	 */
	protected function v3_body( $body ) {
		return $body;
	}

	/**
	 * A `/v3` call carries the route's platform connection, never the `/v2` token.
	 *
	 * @return array
	 * @throws \Uncanny_Automator\App\Infrastructure\Connections\Connection_Not_Found_Exception When the site holds no connection.
	 */
	protected function v3_dispatch_credentials() {
		return $this->helpers->platform_credentials();
	}

	/**
	 * A resend from the logs replays a stored `/v2` call with the token on
	 * file, whichever route this request's calls took before it.
	 *
	 * @param array $params The api_call params being replayed.
	 *
	 * @return array
	 */
	public function refresh_credentials_on_resend( $params ) {
		$current = $this->get_api_endpoint();
		$this->set_api_endpoint( $this->v2_endpoint() );

		try {
			return parent::refresh_credentials_on_resend( $params );
		} finally {
			$this->set_api_endpoint( $current );
		}
	}

	/**
	 * Whether this caller was built on the app's helpers.
	 *
	 * @return bool
	 */
	private function has_app_helpers(): bool {
		$class = $this->helpers_class();

		return $this->helpers instanceof $class;
	}

	/**
	 * Keep a write's time for its action, and record a failed call for the gate.
	 *
	 * @param bool  $write    Whether it is an action's write.
	 * @param mixed $owner    The action that sent it.
	 * @param float $sent_ms  When it went out, on the gate's clock.
	 * @param bool  $answered Whether it was answered with a success.
	 *
	 * @return void
	 */
	private function note_v3_call( $write, $owner, $sent_ms, $answered ) {
		$gate = $this->helpers->local_token_retirement();

		if ( $write ) {
			$this->v3_write = array(
				'owner'    => $owner,
				'sent_ms'  => $sent_ms,
				'ms'       => (int) round( $gate->now_ms() - $sent_ms ),
				'answered' => $answered,
			);
		}

		if ( ! $answered ) {
			$gate->record_failure();
		}
	}
}
