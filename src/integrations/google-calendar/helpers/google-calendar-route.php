<?php
/**
 * Google Calendar Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Google Calendar connection the site holds, and where its calls go.
 *
 * Calendar signs in on `/v2` and keeps that grant (the option
 * `automator_google_calendar_credentials`). While the site holds it, its
 * platform connection is the take-over's alone
 * ({@see Google_Calendar_Account_Adoption::connection()}). Once the gate
 * deleted the grant ({@see Google_Calendar_Local_Token}), the connection is
 * the site's default `google_calendar` row with its Google identity, the row
 * the take-over left; while a take-over's cancellation is still owed, that row
 * is the adopted connection on its way out, and the site holds none.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with Calendar's
 * off-switch `automator_google_calendar_v3_actions`.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Route extends App_V3_Route {

	/** The option the `/v2` grant is stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_google_calendar_credentials';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'google_calendar';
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

		return new Google_Calendar_Account_Adoption();
	}
}
