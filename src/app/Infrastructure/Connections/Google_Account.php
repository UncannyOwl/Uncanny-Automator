<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Connections;

use InvalidArgumentException;

/**
 * A Google account this site holds files for: the Google user behind one or
 * more of the site's Google connections.
 *
 * On the Automator App Platform, connections of Drive, Docs, Slides and Forms
 * with the same `identity_id` are one Google account, so that id names it.
 * Google Sheets is still on `/v2`, with a sign-in of its own that has no
 * `identity_id`; it knows only the account's email. So an account is named by
 * its `identity_id` when one is known, and by its email otherwise, and an
 * account named both ways carries both, which is how Sheets' files and the
 * four apps' files meet ({@see Google_Picked_Files}).
 *
 * @since 8.3.0
 */
final class Google_Account {

	/**
	 * @var string
	 */
	private $identity_id;

	/**
	 * @var string
	 */
	private $email;

	/**
	 * @param string $identity_id The platform's identity id, or ''.
	 * @param string $email       The account's email, or ''.
	 *
	 * @throws InvalidArgumentException When neither names the account.
	 */
	private function __construct( string $identity_id, string $email ) {

		$identity_id = trim( $identity_id );
		$email       = strtolower( trim( $email ) );

		if ( '' === $identity_id && '' === $email ) {
			throw new InvalidArgumentException( 'A Google account needs its identity id or its email.' );
		}

		if ( '' !== $email && false === is_email( $email ) ) {
			throw new InvalidArgumentException( 'A Google account email must be an email address.' );
		}

		$this->identity_id = $identity_id;
		$this->email       = $email;
	}

	/**
	 * The account of a `/v3` connection: its identity id, and its email when the
	 * site knows it.
	 *
	 * @param string $identity_id The connection's `identity_id`.
	 * @param string $email       The account's email, or '' when not known.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the identity id is empty or the email is not one.
	 */
	public static function for_identity( string $identity_id, string $email = '' ): self {

		if ( '' === trim( $identity_id ) ) {
			throw new InvalidArgumentException( 'A Google connection account needs its identity id.' );
		}

		return new self( $identity_id, $email );
	}

	/**
	 * The account of a sign-in that knows only the email (Google Sheets on `/v2`).
	 *
	 * @param string $email The account's email.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the email is empty or not one.
	 */
	public static function for_email( string $email ): self {

		if ( '' === trim( $email ) ) {
			throw new InvalidArgumentException( 'A Google account named by its email needs the email.' );
		}

		return new self( '', $email );
	}

	/**
	 * @return string The platform's identity id; '' when the account is named by its email only.
	 */
	public function identity_id(): string {
		return $this->identity_id;
	}

	/**
	 * @return string The account's email, lower-cased; '' when not known.
	 */
	public function email(): string {
		return $this->email;
	}

	/**
	 * Whether the account is named by its identity id.
	 *
	 * @return bool
	 */
	public function has_identity(): bool {
		return '' !== $this->identity_id;
	}

	/**
	 * The key the account's files are kept under.
	 *
	 * @return string
	 */
	public function key(): string {
		return $this->has_identity() ? 'identity:' . $this->identity_id : 'email:' . $this->email;
	}

	/**
	 * The account's email as a key, or '' when the email is not known: a
	 * take-over compares a sign-in's address by it.
	 *
	 * @return string
	 */
	public function email_key(): string {
		return '' !== $this->email ? 'email:' . $this->email : '';
	}
}
