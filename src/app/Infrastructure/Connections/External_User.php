<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

/**
 * The account a connection signs in as, as the platform describes it beside
 * every connection it answers (the list, the accounts on offer, adopt and
 * bind-existing): its label (for a Google account, the email address), its
 * display name, its photo, and its own id at its vendor.
 *
 * Each is '' when unknown. The photo is kept only
 * as an `https://` address: it is shown as an image on an admin page. The
 * vendor's id (`external_user_id`, 2026-11-27) is sent only for an
 * integration that opts in on the platform (`connections.vendor_id`: Slack
 * alone, its workspace id, which its new-member trigger names); every other
 * integration's is '', and nothing is kept for it.
 *
 * A row keeps what is known in its metadata under the platform's own keys
 * ({@see self::into()}), so a stored row reads back through the same rules.
 *
 * @since 8.3.0
 */
final class External_User {

	private const LABEL      = 'external_user_label';
	private const NAME       = 'external_user_name';
	private const AVATAR_URL = 'external_user_avatar_url';
	private const ID         = 'external_user_id';

	/**
	 * @var string
	 */
	private $label;

	/**
	 * @var string
	 */
	private $name;

	/**
	 * @var string
	 */
	private $avatar_url;

	/**
	 * @var string
	 */
	private $id;

	/**
	 * @param string $label      The account as the provider names it.
	 * @param string $name       Its display name.
	 * @param string $avatar_url Its photo, an https:// address.
	 * @param string $id         Its own id at its vendor.
	 */
	private function __construct( string $label, string $name, string $avatar_url, string $id = '' ) {

		$this->label      = $label;
		$this->name       = $name;
		$this->avatar_url = $avatar_url;
		$this->id         = $id;
	}

	/**
	 * Read the account from the fields of a platform answer, or from a row's
	 * metadata.
	 *
	 * @param array<mixed> $fields The decoded object.
	 *
	 * @return self
	 */
	public static function from_fields( array $fields ): self {

		return new self(
			self::text( $fields, self::LABEL ),
			self::text( $fields, self::NAME ),
			self::https_url( self::text( $fields, self::AVATAR_URL ) ),
			self::text( $fields, self::ID )
		);
	}

	/**
	 * @return string The account as the provider names it, for example an email address; '' when unknown.
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * @return string The account's display name; '' when unknown.
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * @return string The account's photo, an https:// address; '' when unknown.
	 */
	public function avatar_url(): string {
		return $this->avatar_url;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string The account's own id at its vendor (Slack's workspace, `T…`); '' when the integration does not
	 *                opt in, or the account has none.
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * This account, with each fact it does not know taken from `$other`.
	 *
	 * @param self $other The account that fills the gaps.
	 *
	 * @return self
	 */
	public function completed_by( self $other ): self {

		return new self(
			'' !== $this->label ? $this->label : $other->label,
			'' !== $this->name ? $this->name : $other->name,
			'' !== $this->avatar_url ? $this->avatar_url : $other->avatar_url,
			'' !== $this->id ? $this->id : $other->id
		);
	}

	/**
	 * A row's metadata with every fact the account knows written in. A fact it
	 * does not know leaves what the metadata held: an answer that omits the
	 * name never erases the one a row kept.
	 *
	 * @param array<string, mixed> $metadata The row's metadata.
	 *
	 * @return array<string, mixed>
	 */
	public function into( array $metadata ): array {

		$facts = array(
			self::LABEL      => $this->label,
			self::NAME       => $this->name,
			self::AVATAR_URL => $this->avatar_url,
			self::ID         => $this->id,
		);

		foreach ( $facts as $key => $value ) {
			if ( '' !== $value ) {
				$metadata[ $key ] = $value;
			}
		}

		return $metadata;
	}

	/**
	 * @param array<mixed> $source The decoded object.
	 * @param string       $key    The field.
	 *
	 * @return string The field as a string, '' when absent or not scalar.
	 */
	private static function text( array $source, string $key ): string {

		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? trim( (string) $source[ $key ] ) : '';
	}

	/**
	 * @param string $value A photo address as given.
	 *
	 * @return string The address when it is a well-formed https:// URL that
	 *                needs no cleaning, '' otherwise.
	 */
	private static function https_url( string $value ): string {

		$is_https = 0 === strpos( $value, 'https://' )
			&& false !== filter_var( $value, FILTER_VALIDATE_URL )
			&& esc_url_raw( $value, array( 'https' ) ) === $value;

		return $is_https ? $value : '';
	}
}
