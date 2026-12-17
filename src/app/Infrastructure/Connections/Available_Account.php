<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * One account an app can join without a consent screen, as
 * `GET /app/v1/connections/available?integration=<app>` lists it.
 *
 * `integration` is the ACCOUNT's slug, not the app's: a Google Slides entry
 * says `google_drive`, the account the four Google apps share. Joining it
 * posts the app being connected to bind-existing, never this slug
 * ({@see Platform_Connections_Api::bind_existing()}).
 *
 * @since 8.3.0
 */
final class Available_Account {

	/**
	 * @var string
	 */
	private $identity_id;

	/**
	 * @var string
	 */
	private $integration;

	/**
	 * @var External_User
	 */
	private $external_user;

	/**
	 * @param string        $identity_id   The account.
	 * @param string        $integration   The account's slug.
	 * @param External_User $external_user The account as the provider describes it.
	 */
	private function __construct( string $identity_id, string $integration, External_User $external_user ) {

		$this->identity_id   = $identity_id;
		$this->integration   = $integration;
		$this->external_user = $external_user;
	}

	/**
	 * Read one entry of the list; null when it names no account.
	 *
	 * @param mixed $entry One element of the answer's `data`.
	 *
	 * @return self|null
	 */
	public static function from_entry( $entry ): ?self {

		if ( ! is_array( $entry ) ) {
			return null;
		}

		$identity_id = isset( $entry['identity_id'] ) && is_string( $entry['identity_id'] ) ? $entry['identity_id'] : '';
		$integration = isset( $entry['integration'] ) && is_string( $entry['integration'] ) ? strtolower( $entry['integration'] ) : '';

		if ( '' === $identity_id || '' === $integration ) {
			return null;
		}

		return new self( $identity_id, $integration, External_User::from_fields( $entry ) );
	}

	/**
	 * @return string The account, as bind-existing takes it.
	 */
	public function identity_id(): string {
		return $this->identity_id;
	}

	/**
	 * @return string The account's slug (`google_drive` for the four Google apps).
	 */
	public function integration(): string {
		return $this->integration;
	}

	/**
	 * @return string The account as the provider names it; '' when the platform gave none.
	 */
	public function external_user_label(): string {
		return $this->external_user->label();
	}

	/**
	 * @return string The account's display name; '' when the platform gave none.
	 */
	public function external_user_name(): string {
		return $this->external_user->name();
	}

	/**
	 * @return string The account's photo, an https:// address; '' when the platform gave none.
	 */
	public function external_user_avatar_url(): string {
		return $this->external_user->avatar_url();
	}

	/**
	 * @return External_User The account as the platform describes it.
	 */
	public function external_user(): External_User {
		return $this->external_user;
	}
}
