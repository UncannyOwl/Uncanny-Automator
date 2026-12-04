<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Presentation\Admin;

use Uncanny_Automator\App\Plan\Services\License\License_Service;

/**
 * The name of the person who holds the site's license, for the notices that
 * tell an administrator why their AI stopped working.
 *
 * @since 8.1.2
 */
final class Ai_Connection_Stopped_Notices {

	/**
	 * The license holder's name, else their email, else null.
	 *
	 * @param License_Service|null $license The site's license.
	 */
	public static function license_holder( ?License_Service $license = null ): ?string {
		$data = ( $license ?? new License_Service() )->get_license_data();
		if ( ! is_array( $data ) ) {
			return null;
		}
		$name  = is_string( $data['customer_name'] ?? null ) ? trim( $data['customer_name'] ) : '';
		$email = is_string( $data['customer_email'] ?? null ) ? trim( $data['customer_email'] ) : '';
		$found = '' !== $name ? $name : $email;

		return '' !== $found ? $found : null;
	}
}
