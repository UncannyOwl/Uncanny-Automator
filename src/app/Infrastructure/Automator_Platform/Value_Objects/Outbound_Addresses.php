<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Automator_Platform\Value_Objects;

/**
 * What the platform said of the IP addresses it calls apps from
 * (`GET /app/v1/platform/outbound-addresses`): one list for the whole platform.
 *
 * Four answers, each from a named factory:
 *  - LISTED        — the addresses, each with what it is used for (`actions`,
 *                    `triggers`, or both, actions first).
 *  - NOT_AVAILABLE — the platform has none set up (an empty list). Never an
 *                    error: the customer asks support.
 *  - REFUSED       — the platform refused the site's license or signature (401).
 *  - UNREACHABLE   — no answer the site can read: a transport failure, a 5xx,
 *                    or a 200 that is not the listing.
 *
 * A listing keeps only rows whose address is an IP address and that name a
 * use from the closed list; a listing left with no row is NOT_AVAILABLE.
 * Nothing here is stored: the answer lives as long as the request that asked.
 *
 * @since 8.3.0
 */
final class Outbound_Addresses {

	/**
	 * The platform listed its addresses.
	 *
	 * @since 8.3.0
	 */
	public const LISTED = 'listed';

	/**
	 * The platform has no addresses to give.
	 *
	 * @since 8.3.0
	 */
	public const NOT_AVAILABLE = 'not_available';

	/**
	 * The platform refused the site's license or signature.
	 *
	 * @since 8.3.0
	 */
	public const REFUSED = 'refused';

	/**
	 * The site got no answer it can read.
	 *
	 * @since 8.3.0
	 */
	public const UNREACHABLE = 'unreachable';

	/**
	 * What an address is used for, in the order it is told.
	 *
	 * @since 8.3.0
	 */
	public const USES = array( 'actions', 'triggers' );

	/**
	 * @var string One of the states above.
	 */
	private $state;

	/**
	 * @var list<array{address: string, used_for: list<string>}>
	 */
	private $addresses;

	/**
	 * @param string                                                $state     One of the states above.
	 * @param list<array{address: string, used_for: list<string>}> $addresses Empty unless LISTED.
	 */
	private function __construct( string $state, array $addresses ) {
		$this->state     = $state;
		$this->addresses = $addresses;
	}

	/**
	 * The platform's listing, as it sent `addresses`.
	 *
	 * @since 8.3.0
	 *
	 * @param array<mixed> $rows The listing's rows.
	 *
	 * @return self LISTED, or NOT_AVAILABLE when no row is an address with a known use.
	 */
	public static function from_listing( array $rows ): self {

		$addresses = array();
		foreach ( $rows as $row ) {
			$address = self::address_of( $row );
			if ( null !== $address ) {
				$addresses[] = $address;
			}
		}

		return array() === $addresses ? self::not_available() : new self( self::LISTED, $addresses );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public static function not_available(): self {
		return new self( self::NOT_AVAILABLE, array() );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public static function refused(): self {
		return new self( self::REFUSED, array() );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return self
	 */
	public static function unreachable(): self {
		return new self( self::UNREACHABLE, array() );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string One of the states above.
	 */
	public function state(): string {
		return $this->state;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return list<array{address: string, used_for: list<string>}> Empty unless LISTED.
	 */
	public function addresses(): array {
		return $this->addresses;
	}

	/**
	 * One listing row, or null when it is no IP address with a known use.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array{address: string, used_for: list<string>}|null
	 */
	private static function address_of( $row ): ?array {

		if ( ! is_array( $row ) || ! is_string( $row['address'] ?? null ) || false === filter_var( $row['address'], FILTER_VALIDATE_IP ) ) {
			return null;
		}

		$said     = is_array( $row['used_for'] ?? null ) ? array_filter( $row['used_for'], 'is_string' ) : array();
		$used_for = array_values( array_intersect( self::USES, $said ) );

		return array() === $used_for ? null : array(
			'address'  => $row['address'],
			'used_for' => $used_for,
		);
	}
}
