<?php
/**
 * Google Sheets Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Sheet;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Google Sheets connection the site holds, and where its calls go.
 *
 * A site that holds the `/v2` Sheets grant (the option `_uncannyowl_google_sheet_settings`)
 * signed in before Sheets joined the shared Google account; its platform
 * connection is the take-over's own ({@see Google_Sheet_Account_Adoption::connection()}).
 * A site without that grant connects Sheets through the shared Google
 * account, as Google Docs does; its connection is its default `google_sheets`
 * row. While a take-over's cancellation is still owed, that row is the
 * adopted connection on its way out, and the site holds no connection.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with Sheets'
 * off-switch `automator_google_sheets_v3_actions`. Triggers use the same
 * connection whichever way the calls go.
 *
 * @since 8.3.0
 */
final class Google_Sheet_Route extends App_V3_Route {

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'google_sheets';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return Google_Sheet_Helpers::OPTION_KEY;
	}

	/**
	 * @return App_Account_Adoption
	 */
	protected function new_adoption(): App_Account_Adoption {

		return new Google_Sheet_Account_Adoption();
	}

	/**
	 * Whether the site holds the `/v2` Sheets grant, Sheets' local token.
	 *
	 * @return bool
	 */
	public function has_local_grant(): bool {

		return $this->has_local_token();
	}

	/**
	 * Whether Sheets connects through the shared Google account on this site:
	 * it holds no `/v2` grant.
	 *
	 * @return bool
	 */
	public function is_shared_account(): bool {

		return ! $this->has_local_grant();
	}
}
