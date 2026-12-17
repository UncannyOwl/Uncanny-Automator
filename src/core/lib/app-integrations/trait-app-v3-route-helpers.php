<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * The helpers of an app moving from `/v2` to `/v3`: its route, the gate that
 * deletes its local `/v2` token once `/v3` is proven, and the envelope its
 * `/v3` calls carry. Each is built on first use; tests set the first two.
 *
 * | The app supplies    | What it is                                                     |
 * |---------------------|----------------------------------------------------------------|
 * | `new_route()`       | its {@see App_V3_Route}                                        |
 * | `new_local_token()` | its {@see App_Local_Token}, built on these helpers and the api |
 *
 * For helpers extending {@see App_Helpers}.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait App_V3_Route_Helpers {

	/**
	 * Which connection the site holds and where its calls go; built on first use, set by tests.
	 *
	 * @var App_V3_Route|null
	 */
	private $route = null;

	/**
	 * The gate that deletes the `/v2` token once `/v3` is proven; built on first use, set by tests.
	 *
	 * @var App_Local_Token_Retirement|null
	 */
	private $local_token_retirement = null;

	/**
	 * The app's route.
	 *
	 * @return App_V3_Route
	 */
	abstract protected function new_route(): App_V3_Route;

	/**
	 * The app's local token, as the gate sees it.
	 *
	 * @return App_Local_Token
	 */
	abstract protected function new_local_token(): App_Local_Token;

	/**
	 * Which connection the site holds, and where the app's calls go.
	 *
	 * @return App_V3_Route
	 */
	public function route() {
		if ( null === $this->route ) {
			$this->route = $this->new_route();
		}

		return $this->route;
	}

	/**
	 * The connection the core label store (`automator_vendor_field_labels()`)
	 * keys an app's field names by: the platform connection the site holds,
	 * whichever route its actions take ('' while it holds none). A trigger's
	 * reads go on that connection; a `/v2` read beside it is the same account,
	 * the one the take-over adopted. Switching the actions' route never moves
	 * the names.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function label_connection_id() {
		$connection = $this->route()->connection();

		return null !== $connection ? $connection->connection_id() : '';
	}

	/**
	 * The gate that deletes a taken-over site's `/v2` token once the app is
	 * proven on `/v3`.
	 *
	 * @return App_Local_Token_Retirement
	 */
	public function local_token_retirement() {
		if ( null === $this->local_token_retirement ) {
			$this->local_token_retirement = new App_Local_Token_Retirement( $this->new_local_token() );
		}

		return $this->local_token_retirement;
	}

	/**
	 * The envelope a `/v3` call carries: the route's platform connection.
	 *
	 * @return array{connection_id: string, connection_signature: string}
	 * @throws \Uncanny_Automator\App\Infrastructure\Connections\Connection_Not_Found_Exception When the site holds no connection.
	 */
	public function platform_credentials() {
		return $this->route()->credentials( (string) $this->get_name() );
	}
}
