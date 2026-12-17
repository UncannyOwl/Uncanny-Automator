<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects\Outbound_Addresses;

/**
 * Asks the platform for the IP addresses it calls apps from:
 * `GET /app/v1/platform/outbound-addresses`, one list for the whole platform.
 *
 * Sent through Platform_Http, so the license headers and the site signature
 * are added on the way out as for every platform-plane call. The platform
 * answers `no-store`, and so does this client: every read asks again, and the
 * answer is never written to an option, a transient or the object cache.
 *
 *  | The platform answers                    | Read as        |
 *  |-----------------------------------------|----------------|
 *  | 200, `data.addresses` with a row        | LISTED         |
 *  | 200, `data.addresses` empty             | NOT_AVAILABLE  |
 *  | 401 (license refused, or no signature)  | REFUSED        |
 *  | anything else, or no answer             | UNREACHABLE    |
 *
 * @since 8.3.0
 */
final class Outbound_Addresses_Client {

	/**
	 * @var object Platform_Http-compatible transport.
	 */
	private $http;

	/**
	 * @param object|null $http Injectable transport; Platform_Http when none is given.
	 */
	public function __construct( ?object $http = null ) {
		$this->http = $http ?? new Platform_Http();
	}

	/**
	 * Ask the platform now.
	 *
	 * @since 8.3.0
	 *
	 * @return Outbound_Addresses
	 */
	public function read(): Outbound_Addresses {

		$answer = (array) $this->http->get( $this->url(), array() );
		$status = (int) ( $answer['statusCode'] ?? 0 );

		if ( 401 === $status ) {
			return Outbound_Addresses::refused();
		}

		$rows = $answer['data']['addresses'] ?? null;
		if ( 200 !== $status || ! is_array( $rows ) ) {
			return Outbound_Addresses::unreachable();
		}

		return Outbound_Addresses::from_listing( $rows );
	}

	/**
	 * @return string
	 */
	private function url(): string {

		$base = defined( 'AUTOMATOR_API_URL' )
			? rtrim( (string) AUTOMATOR_API_URL, '/' )
			: 'https://api.automatorplugin.com';

		return $base . AUTOMATOR_PLATFORM_API_PATH . '/platform/outbound-addresses';
	}
}
