<?php
/**
 * Trigger Target Limits.
 *
 * @package Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities
 * @since 8.3.0
 */

declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Services\Utilities;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;

/**
 * Keeps an app's configured trigger targets within the trigger limits the platform's listing states for the app
 * ({@see Capability_Discovery::trigger_limit()}): `targets_per_intent` (targets in one set), `events_per_target`
 * (event types one target names) and `events_per_intent` (event types over the set's targets). The site keeps no copy
 * of a figure, so a figure the platform raises or lowers is the one the next build keeps to.
 *
 * The targets are kept in order while they fit; the first that does not fit and every one after it are past the
 * limit, so a build keeps the same targets every time. A figure the listing does not state (not read yet, or a
 * listing without it) is never assumed: the site's own bound is off and none is applied for it, as a list filter the
 * listing gives no figure for is off and the site filters, so the platform's check is the only one.
 *
 * @since 8.3.0
 */
final class Trigger_Target_Limits {

	/**
	 * The app's slug in the platform's listing.
	 *
	 * @var string
	 */
	private string $slug;

	/**
	 * The platform's listing, which states the app's trigger limits.
	 *
	 * @var Capability_Discovery
	 */
	private Capability_Discovery $capabilities;

	/**
	 * @param string                    $slug         The app's slug in the platform's listing, such as `drip`.
	 * @param Capability_Discovery|null $capabilities The platform's listing; the cached one by default.
	 */
	public function __construct( string $slug, ?Capability_Discovery $capabilities = null ) {
		$this->slug         = $slug;
		$this->capabilities = $capabilities ?? new Capability_Discovery();
	}

	/**
	 * The targets the listed limits take, the keys of the targets past them, and the line that says why, for the log.
	 *
	 * @param array[] $targets Targets in the order a build keeps them, each with `client_target_key` and `event_types`.
	 * @param string  $label   The app's name, for the log line, such as `Drip`.
	 *
	 * @return array{targets: array[], over_limit: string[], left_out: string[]}
	 */
	public function keep( array $targets, string $label ): array {
		$most_targets    = $this->capabilities->trigger_limit( $this->slug, 'targets_per_intent' );
		$most_per_target = $this->capabilities->trigger_limit( $this->slug, 'events_per_target' );
		$most_events     = $this->capabilities->trigger_limit( $this->slug, 'events_per_intent' );

		$kept   = array();
		$over   = array();
		$events = 0;
		foreach ( array_values( $targets ) as $target ) {
			$count = count( $target['event_types'] );
			if ( array() !== $over || self::past( $most_targets, count( $kept ) + 1 ) || self::past( $most_per_target, $count ) || self::past( $most_events, $events + $count ) ) {
				$over[] = $target['client_target_key'];
				continue;
			}
			$events += $count;
			$kept[]  = $target;
		}

		return array(
			'targets'    => $kept,
			'over_limit' => $over,
			'left_out'   => array() === $over ? array() : array( self::line( $label, count( $kept ), $most_targets, $most_events, $most_per_target ) ),
		);
	}

	/**
	 * Whether `$count` is past a listed figure. A figure the listing does not state bounds nothing.
	 *
	 * @param int|null $most  The listed figure, null when the listing states none.
	 * @param int      $count The count.
	 *
	 * @return bool
	 */
	private static function past( ?int $most, int $count ): bool {
		return null !== $most && $most < $count;
	}

	/**
	 * The log line for targets left out: each listed figure.
	 *
	 * @param string   $label           The app's name.
	 * @param int      $kept            How many targets were kept.
	 * @param int|null $most_targets    The listed `targets_per_intent`.
	 * @param int|null $most_events     The listed `events_per_intent`.
	 * @param int|null $most_per_target The listed `events_per_target`.
	 *
	 * @return string
	 */
	private static function line( string $label, int $kept, ?int $most_targets, ?int $most_events, ?int $most_per_target ): string {
		$figures = array_filter(
			array(
				null === $most_targets ? '' : sprintf( '%d targets in one set', $most_targets ),
				null === $most_events ? '' : sprintf( '%d events in one set', $most_events ),
				null === $most_per_target ? '' : sprintf( '%d events in one target', $most_per_target ),
			)
		);

		return sprintf( '%1$s targets past the first %2$d left out: the platform takes at most %3$s.', $label, $kept, implode( ', ', $figures ) );
	}
}
