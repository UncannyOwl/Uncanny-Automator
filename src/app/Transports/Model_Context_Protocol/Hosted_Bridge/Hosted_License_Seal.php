<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge;

use Uncanny_Automator\App\Application\Mcp\Hosted_App;

/**
 * Seals the site's license so that only the hosted service can read it.
 *
 * The license travels in the OAuth token reply, and that reply answers whoever
 * holds the approval code and its PKCE verifier: an administrator can start
 * the flow and redeem their own code. A subsite-only administrator on a
 * network cannot read the license key any other way, so it never leaves
 * WordPress in the clear. It is encrypted to the public key the hosted service
 * publishes, and bound to this site's own MCP address so a license sealed here
 * is no use sent from another site.
 *
 * The encryption is HPKE (RFC 9180) in base mode with DHKEM(X25519,
 * HKDF-SHA256), HKDF-SHA256 and ChaCha20-Poly1305, built on the sodium
 * functions PHP has or WordPress polyfills.
 *
 * @since 8.1.2
 */
final class Hosted_License_Seal {

	/** Bound into the encryption on both sides: the purpose of what is sealed. */
	public const INFO = 'automator-site-license-v1';

	private const KEY_PATH = '/.well-known/automator-site-license-key';

	/** The hosted service publishes its key as cacheable for this long. */
	private const KEY_LIFETIME = HOUR_IN_SECONDS;

	/** A token reply is waiting on this, so it gives up quickly. */
	private const FETCH_TIMEOUT = 5;

	/** DHKEM(X25519, HKDF-SHA256). */
	private const KEM_SUITE = "KEM\x00\x20";

	/** That KEM with HKDF-SHA256 and ChaCha20-Poly1305. */
	private const HPKE_SUITE = "HPKE\x00\x20\x00\x01\x00\x03";

	/**
	 * @var Hosted_Http_Transport
	 */
	private $transport;

	/**
	 * @var string
	 */
	private $base_url;

	/**
	 * @param Hosted_Http_Transport|null $transport Requests to the hosted service.
	 * @param string|null                $base_url  The hosted service the key belongs to.
	 */
	public function __construct( ?Hosted_Http_Transport $transport = null, ?string $base_url = null ) {
		$this->base_url  = $base_url ?? Hosted_App::base_url();
		$this->transport = $transport ?? new Hosted_Http_Transport( $this->base_url );
	}

	/**
	 * The license as it is sent: sealed, with the ID of the key it was sealed to.
	 *
	 * @param array{license_key:string,item_name:string} $license     The site's license.
	 * @param string                                     $mcp_address This site's MCP address, sealed in as `resource`.
	 *
	 * @return array{key_id:string,sealed:string}|null Null when it cannot be sealed: nothing is sent then.
	 */
	public function seal_license( array $license, string $mcp_address ): ?array {
		$key = $this->public_key();
		if ( null === $key ) {
			return null;
		}
		$plaintext = wp_json_encode(
			array(
				'license_key' => (string) $license['license_key'],
				'item_name'   => (string) $license['item_name'],
				'resource'    => $mcp_address,
			)
		);
		if ( false === $plaintext ) {
			return null;
		}
		try {
			$sealed = self::seal( $key['key'], $plaintext, self::INFO );
		} catch ( \Throwable $error ) {
			return null;
		}

		return array(
			'key_id' => $key['key_id'],
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary ciphertext in a JSON reply.
			'sealed' => base64_encode( $sealed ),
		);
	}

	/**
	 * Encrypt to a public key so that only its private key reads the result.
	 *
	 * Returns the encapsulated key followed by the ciphertext, as RFC 9180's
	 * single-shot encryption does.
	 *
	 * @param string      $recipient_public The recipient's raw X25519 public key.
	 * @param string      $plaintext        What to seal.
	 * @param string      $info             The purpose both sides bind in.
	 * @param string|null $ephemeral_secret A fixed sender key, for test vectors only.
	 *
	 * @return string
	 *
	 * @throws \InvalidArgumentException When the key is not an X25519 public key.
	 */
	public static function seal( string $recipient_public, string $plaintext, string $info, ?string $ephemeral_secret = null ): string {
		if ( SODIUM_CRYPTO_BOX_PUBLICKEYBYTES !== strlen( $recipient_public ) ) {
			throw new \InvalidArgumentException( 'The recipient key is not an X25519 public key.' );
		}
		$sender = $ephemeral_secret ?? sodium_crypto_box_secretkey( sodium_crypto_box_keypair() );
		$enc    = sodium_crypto_scalarmult_base( $sender );
		$shared = sodium_crypto_scalarmult( $sender, $recipient_public );
		if ( hash_equals( str_repeat( "\x00", SODIUM_CRYPTO_SCALARMULT_BYTES ), $shared ) ) {
			throw new \InvalidArgumentException( 'The recipient key is not an X25519 public key.' );
		}

		// DHKEM: the shared secret both sides derive from the key exchange.
		$kem_secret = self::labeled_expand(
			self::KEM_SUITE,
			self::labeled_extract( self::KEM_SUITE, '', 'eae_prk', $shared ),
			'shared_secret',
			$enc . $recipient_public,
			32
		);

		// Key schedule, base mode: no pre-shared key.
		$context = "\x00"
			. self::labeled_extract( self::HPKE_SUITE, '', 'psk_id_hash', '' )
			. self::labeled_extract( self::HPKE_SUITE, '', 'info_hash', $info );
		$secret  = self::labeled_extract( self::HPKE_SUITE, $kem_secret, 'secret', '' );

		return $enc . sodium_crypto_aead_chacha20poly1305_ietf_encrypt(
			$plaintext,
			'',
			self::labeled_expand( self::HPKE_SUITE, $secret, 'base_nonce', $context, 12 ),
			self::labeled_expand( self::HPKE_SUITE, $secret, 'key', $context, 32 )
		);
	}

	/**
	 * Where the published key is kept for one hosted service.
	 *
	 * @param string $base_url The hosted service.
	 *
	 * @return string
	 */
	public static function transient_name( string $base_url ): string {
		// A site pointed at another hosted service never seals to the old one's key.
		return 'automator_mcp_license_seal_' . substr( hash( 'sha256', $base_url ), 0, 16 );
	}

	/**
	 * The hosted service's current public key, kept for an hour.
	 *
	 * @return array{key_id:string,key:string}|null Null when there is none to use. Never kept.
	 */
	private function public_key(): ?array {
		$name = self::transient_name( $this->base_url );
		$kept = get_transient( $name );
		if ( is_array( $kept ) ) {
			$key = $this->checked( $kept );
			if ( null !== $key ) {
				return $key;
			}
		}

		$reply = $this->transport->request( 'GET', self::KEY_PATH, array( 'Accept' => 'application/json' ), '', self::FETCH_TIMEOUT );
		if ( ! is_array( $reply ) || 200 !== (int) ( $reply['status'] ?? 0 ) ) {
			return null;
		}
		$published = json_decode( (string) ( $reply['body'] ?? '' ), true );
		$key       = is_array( $published ) ? $this->checked( $published ) : null;
		if ( null === $key ) {
			return null;
		}
		set_transient(
			$name,
			array(
				'key_id'     => $published['key_id'],
				'public_key' => $published['public_key'],
				'info'       => $published['info'],
			),
			self::KEY_LIFETIME
		);

		return $key;
	}

	/**
	 * A published key this class can seal to.
	 *
	 * @param array $published What the hosted service published, or what was kept of it.
	 *
	 * @return array{key_id:string,key:string}|null
	 */
	private function checked( array $published ): ?array {
		$key_id = $published['key_id'] ?? null;
		$public = $published['public_key'] ?? null;
		if ( ! is_string( $key_id ) || '' === $key_id || strlen( $key_id ) > 64 || ! is_string( $public ) ) {
			return null;
		}
		// The key is for this purpose and this encryption, or it is not used.
		if ( self::INFO !== ( $published['info'] ?? null ) ) {
			return null;
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- A public key published as URL-safe base64.
		$key = base64_decode( strtr( $public, '-_', '+/' ), true );
		if ( false === $key || SODIUM_CRYPTO_BOX_PUBLICKEYBYTES !== strlen( $key ) ) {
			return null;
		}

		return array(
			'key_id' => $key_id,
			'key'    => $key,
		);
	}

	/**
	 * RFC 9180 LabeledExtract with HKDF-SHA256.
	 */
	private static function labeled_extract( string $suite, string $salt, string $label, string $input ): string {
		return hash_hmac( 'sha256', 'HPKE-v1' . $suite . $label . $input, $salt, true );
	}

	/**
	 * RFC 9180 LabeledExpand with HKDF-SHA256, for the lengths used here.
	 */
	private static function labeled_expand( string $suite, string $key, string $label, string $context, int $length ): string {
		// One HMAC block covers every length this class asks for (32 bytes at most).
		return substr( hash_hmac( 'sha256', pack( 'n', $length ) . 'HPKE-v1' . $suite . $label . $context . "\x01", $key, true ), 0, $length );
	}
}
