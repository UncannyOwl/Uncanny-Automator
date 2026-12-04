<?php
/**
 * Allocation observation lifetime.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Domain;

/**
 * Says how long one allocation observation answers the feature policy.
 *
 * An observation is asked for again only when a newer one could change what
 * the site shows. The rule is written in POLICY.md beside this class.
 */
final class Allocation_Observation_Lifetime {

	/**
	 * A row that already shows every product feature. A newer observation could
	 * only hide features, and a site may show them for one more day.
	 */
	public const SETTLED_SECONDS = 86400;

	/**
	 * A row that a new allocation would change, and a row that could not be
	 * resolved. The site owner is waiting for product features to appear.
	 */
	public const AWAITING_SECONDS = 300;

	/**
	 * Get the lifetime of an observation for a row that reads an allocation.
	 *
	 * Policy_State_Resolver::reads_allocation() says which license situations
	 * read one. A site outside them needs no observation at all.
	 *
	 * @param Policy_State $state Resolved policy row.
	 *
	 * @return int Seconds.
	 */
	public static function for_state( Policy_State $state ): int {
		return Feature_State_Policy::shows_every_product_feature( $state )
			? self::SETTLED_SECONDS
			: self::AWAITING_SECONDS;
	}

	/**
	 * Get the lifetime to use when no policy row could be resolved.
	 *
	 * @return int
	 */
	public static function for_unresolved_state(): int {
		return self::AWAITING_SECONDS;
	}
}
