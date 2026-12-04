<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Server;

use Throwable;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Token_Manager;

/**
 * The AI apps connected straight to this site's MCP endpoint, without the
 * hosted service, and who approved each one.
 *
 * The MCP settings are saved once for the whole site, so they apply to these
 * apps as much as to the ones the hosted service lists. The hosted service's
 * own sign-in is left out: it stands for the hosted apps, which are named one
 * by one from the hosted inventory.
 *
 * @since 8.1.2
 */
final class Direct_Ai_Clients {

	/**
	 * @var OAuth_Client_Registry
	 */
	private $registry;

	/**
	 * @var Token_Manager
	 */
	private $token_manager;

	/**
	 * @var OAuth_Artifact_Store
	 */
	private $artifact_store;

	/**
	 * @param OAuth_Client_Registry|null $registry       The registered apps.
	 * @param Token_Manager|null         $token_manager  Access tokens, for who holds one.
	 * @param OAuth_Artifact_Store|null  $artifact_store Renewal grants, for who holds one.
	 */
	public function __construct( ?OAuth_Client_Registry $registry = null, ?Token_Manager $token_manager = null, ?OAuth_Artifact_Store $artifact_store = null ) {
		$this->registry       = $registry ?? new OAuth_Client_Registry();
		$this->token_manager  = $token_manager ?? new Token_Manager();
		$this->artifact_store = $artifact_store ?? new OAuth_Artifact_Store();
	}

	/**
	 * One entry per app and person: an app two administrators approved is listed twice.
	 *
	 * @return list<array{name:string,connected_by:string}> Empty when the list cannot be read.
	 */
	public function connected(): array {
		try {
			$names = array();
			foreach ( $this->registry->list_clients() as $client ) {
				if ( ! is_array( $client ) || empty( $client['active'] ) || ! is_string( $client['client_id'] ?? null ) || '' === $client['client_id'] ) {
					continue;
				}
				if ( Hosted_Agent_Access::allows_client( $client ) ) {
					continue;
				}
				$names[ $client['client_id'] ] = (string) ( $client['name'] ?? '' );
			}
			if ( array() === $names ) {
				return array();
			}

			$ids     = array_keys( $names );
			$access  = $this->token_manager->get_active_client_users( $ids );
			$renewal = $this->artifact_store->get_active_client_users( $ids );
			if ( null === $access || null === $renewal ) {
				return array();
			}

			$listed = array();
			foreach ( $names as $client_id => $name ) {
				$user_ids = array_unique( array_map( 'intval', array_merge( $access[ $client_id ] ?? array(), $renewal[ $client_id ] ?? array() ) ) );
				sort( $user_ids );
				foreach ( $user_ids as $user_id ) {
					$user = get_userdata( $user_id );
					if ( false === $user ) {
						continue;
					}
					$listed[] = array(
						'name'         => $name,
						'connected_by' => '' !== $user->display_name ? $user->display_name : $user->user_login,
					);
				}
			}

			return $listed;
		} catch ( Throwable $error ) {
			return array();
		}
	}
}
