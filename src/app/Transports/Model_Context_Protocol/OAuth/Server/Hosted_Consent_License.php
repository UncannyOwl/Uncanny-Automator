<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Server;

use Uncanny_Automator\App\Plan\Services\License\License_Service;

/**
 * What the approval page says about the site's license when someone
 * connects through Uncanny Automator MCP: whose license it is, whether it is
 * free or Pro, and whether its holder will be told about the connection.
 *
 * Anyone who administers the site can connect their own AI to it, so the
 * person approving may not hold the license. The hosted app names the
 * connecting Automator account in its registration; when that account is the
 * license holder's, they aren't told about themselves.
 *
 * @since 8.1.2
 */
final class Hosted_Consent_License {

	/**
	 * @var License_Service
	 */
	private $license;

	/**
	 * @param License_Service|null $license The site's license.
	 */
	public function __construct( ?License_Service $license = null ) {
		$this->license = $license ?? new License_Service();
	}

	/**
	 * The license lines for one approval, or null when the site holds no
	 * license that names a person.
	 *
	 * @param string $connecting_account Email of the Automator account connecting, or ''.
	 *
	 * @return array{plan:string,holder:string,free:bool,tell_holder:bool}|null
	 */
	public function describe( string $connecting_account ): ?array {
		$data = $this->license->get_license_data();
		if ( ! is_array( $data ) || 'valid' !== ( $data['license'] ?? '' ) ) {
			return null;
		}

		$email  = is_string( $data['customer_email'] ?? null ) ? trim( $data['customer_email'] ) : '';
		$name   = is_string( $data['customer_name'] ?? null ) ? trim( $data['customer_name'] ) : '';
		$holder = '' !== $name ? $name : $email;
		if ( '' === $holder ) {
			return null;
		}

		$free = 'pro' !== $this->license->get_license_type();

		return array(
			'plan'        => $free ? esc_html_x( 'Free', 'Site license plan', 'uncanny-automator' ) : esc_html_x( 'Pro', 'Site license plan', 'uncanny-automator' ),
			'holder'      => $holder,
			'free'        => $free,
			'tell_holder' => '' === $email || 0 !== strcasecmp( $email, trim( $connecting_account ) ),
		);
	}
}
