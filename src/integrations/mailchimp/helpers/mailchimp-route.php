<?php
/**
 * Mailchimp Route
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Mailchimp connection the site holds, and where its calls go.
 *
 * Mailchimp signs in on `/v2` only (its app allows one redirect address), and
 * the site keeps that sign-in in `_uncannyowl_mailchimp_settings`: the token
 * at `access_token`, the data centre at `dc`. A site that has it is taken over
 * ({@see Mailchimp_Account_Adoption}); its connection is the take-over's alone.
 * Where the calls go is {@see App_V3_Route}'s rule, with Mailchimp's
 * off-switch `automator_mailchimp_v3_actions`.
 *
 * @since 8.3.0
 */
final class Mailchimp_Route extends App_V3_Route {

	/** The option the `/v2` sign-in is stored in. */
	const LOCAL_TOKEN_OPTION = '_uncannyowl_mailchimp_settings';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'mailchimp';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return self::LOCAL_TOKEN_OPTION;
	}

	/**
	 * @return App_Account_Adoption
	 */
	protected function new_adoption(): App_Account_Adoption {

		return new Mailchimp_Account_Adoption();
	}

	/**
	 * Whether a stored grant is the `/v2` sign-in. A sign-in stored before 7.3 may be an object.
	 *
	 * @param mixed $grant The option's value.
	 *
	 * @return bool
	 */
	protected function holds_token( $grant ): bool {

		return '' !== Mailchimp_Adoption_Context::access_token( $grant );
	}
}
