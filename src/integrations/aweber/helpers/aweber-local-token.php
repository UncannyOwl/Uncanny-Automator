<?php
/**
 * AWeber Local Token
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use Uncanny_Automator\Automator_Option_Formatter;
use RuntimeException;

/**
 * The `/v2` AWeber tokens (the option `automator_aweber_credentials`), as the
 * shared gate that deletes them once AWeber is proven on `/v3` sees them
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}; the
 * platform's `README-v3.md`, "Moving a `/v2` integration onto the platform",
 * step 6). The platform keeps nothing of a `/v2` grant.
 *
 * The one resource is the accounts each sign-in reaches: the gate reads them
 * on both paths whether or not a recipe is live (`get_accounts` and
 * `get-accounts`: free, the same AWeber call on the platform) and compares
 * each account's id and uuid, in AWeber's order. A sign-in to another AWeber
 * login lists other accounts, so its tokens are kept. Nothing is written.
 *
 * The deletion is bound to what the proof read, as Slack's is: the platform
 * connection the `/v3` read went on and the `/v2` tokens the `/v2` request was
 * sent with. A `/v2` read proves the stored tokens only when they still hold
 * the access token the request carried (one the read refreshed included); a
 * sign-in that stored other tokens while it was in flight fails the read, and
 * the gate reads again later. A sign-in to another login that becomes the
 * default after the proof, or a `/v2` sign-in that stores other tokens, keeps
 * them: they are the `/v2` fallback the off-switch sends actions back to.
 *
 * @property Aweber_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Aweber_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	const ACTION_CODES = array(
		'AWEBER_SUBSCRIBER_ADD_CODE',
		'AWEBER_SUBSCRIBER_UPDATE_CODE',
		'AWEBER_SUBSCRIBER_TAG_ADD_CODE',
	);

	/** The one resource: the accounts the sign-in reaches. */
	private const ACCOUNTS = 'accounts';

	/**
	 * The platform connection the last `/v3` read went on; '' while none was made.
	 *
	 * @var string
	 */
	private $checked_connection = '';

	/**
	 * The `/v2` tokens as stored when the last `/v2` read was made; null while none was made.
	 *
	 * @var string|null
	 */
	private $checked_token = null;

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The accounts, always, live recipe or not: a dead token shows on every action a draft published later holds.
	 *
	 * @return array<string, string> The resource, named as the settings page names it.
	 */
	public function live_resources(): array {

		return array( self::ACCOUNTS => esc_html_x( 'AWeber accounts', 'AWeber', 'uncanny-automator' ) );
	}

	/**
	 * One network read of the accounts on the route.
	 *
	 * @param string $resource_id The accounts.
	 * @param bool   $v3          Whether the read goes to `/v3/aweber`.
	 *
	 * @return array{accounts: array<int, array{0: string, 1: string}>}
	 * @throws RuntimeException When there is no caller to read with, the resource is not the accounts, or the path
	 *                          lists none.
	 * @throws \Exception       When the path cannot read the accounts.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::ACCOUNTS !== $resource_id ) {
			throw new RuntimeException( 'AWeber reads only its accounts.' );
		}

		$connection = $v3 ? $this->helpers->route()->connection() : null;

		if ( ! $v3 ) {
			$caller->take_sent_v2_token();
		}

		$accounts = $caller->on_route(
			$v3,
			static function ( Aweber_Api_Caller $api ): array {
				$accounts = array();
				foreach ( Aweber_Api_Caller::account_entries( $api->get_accounts() ) as $account ) {
					$accounts[] = array( $account['id'], $account['uuid'] );
				}

				return $accounts;
			}
		);

		// No account, or one without its uuid, proves nothing: it is a failed read, never a match.
		if ( array() === $accounts || in_array( '', array_column( $accounts, 1 ), true ) ) {
			throw new RuntimeException( 'The AWeber accounts are not known.' );
		}

		if ( $v3 ) {
			$this->checked_connection = null !== $connection ? $connection->connection_id() : '';
		} else {
			$this->checked_token = $this->stored_tokens_sent( $caller->take_sent_v2_token() );
		}

		return array( self::ACCOUNTS => $accounts );
	}

	/**
	 * The `/v2` tokens as stored, when they hold the access token the request was sent with: read after the call, so a
	 * refresh the read made is the version the proof holds.
	 *
	 * @param string $sent The access token the `/v2` request was sent with.
	 *
	 * @return string The stored value.
	 * @throws RuntimeException When the stored tokens are not the ones the request was sent with.
	 */
	private function stored_tokens_sent( string $sent ): string {
		$stored = automator_options()->get_stored_value( Aweber_Route::LOCAL_TOKEN_OPTION );
		$tokens = null !== $stored ? Automator_Option_Formatter::format_value( $stored, null, null, Aweber_Route::LOCAL_TOKEN_OPTION ) : null;

		if ( '' === $sent || ! is_array( $tokens ) || ( $tokens['access_token'] ?? null ) !== $sent ) {
			throw new RuntimeException( 'The AWeber tokens changed while they were read.' );
		}

		return $stored;
	}

	/**
	 * The tokens go only while the site still uses the connection the `/v3` read went on, and only the tokens the
	 * `/v2` read used: the database's stored value, deleted only while it is still stored.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function delete_local_token(): void {

		$connection = $this->helpers->route()->connection();
		if ( '' === $this->checked_connection || null === $connection || $this->checked_connection !== $connection->connection_id() ) {
			return;
		}

		$stored = automator_options()->get_stored_value( Aweber_Route::LOCAL_TOKEN_OPTION );
		if ( null === $stored || null === $this->checked_token || $stored !== $this->checked_token ) {
			return;
		}

		automator_options()->delete_option_if_unchanged( Aweber_Route::LOCAL_TOKEN_OPTION, $stored );
	}
}
