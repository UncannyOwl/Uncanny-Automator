<?php
/**
 * Constant Contact Route
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_Account_Adoption;
use Uncanny_Automator\App_Integrations\App_V3_Route;

/**
 * Which Constant Contact connection the site holds, and where its calls go.
 *
 * The `/v2` sign-in leaves its tokens in the option
 * `automator_contant_contact_integration_credentials` (the typo is the
 * released plugin's). While the site holds them, its platform connection is
 * the take-over's alone ({@see Constant_Contact_Account_Adoption}); once the
 * gate deleted them ({@see Constant_Contact_Local_Token}), the connection is
 * the site's default `constant-contact` row.
 *
 * Where the calls go is {@see App_V3_Route}'s rule, with Constant Contact's
 * off-switch `automator_constant-contact_v3_actions`, which works only until the
 * take-over lands ({@see uses_v3()}).
 *
 * @since 8.3.0
 */
final class Constant_Contact_Route extends App_V3_Route {

	/** The option the `/v2` tokens are stored in. */
	const LOCAL_TOKEN_OPTION = 'automator_contant_contact_integration_credentials';

	/**
	 * @return string
	 */
	protected function platform_slug(): string {

		return 'constant-contact';
	}

	/**
	 * @return string
	 */
	public function local_token_option(): string {

		return self::LOCAL_TOKEN_OPTION;
	}

	/**
	 * Whether the calls go to `/v3`. Once the take-over landed the `/v2` tokens are spent (Automator-Platform
	 * `app/Integrations/ConstantContact/README.md`: "the tokens it held are spent"), so the off-switch can't send the
	 * site back to them: a site that still holds them beside the take-over's connection calls `/v3` whatever the
	 * switch says. Before the take-over the shared rule decides, as for every app.
	 *
	 * @return bool
	 */
	public function uses_v3(): bool {

		if ( $this->has_local_token() && null !== $this->connection() ) {
			return true;
		}

		return parent::uses_v3();
	}

	/**
	 * @return App_Account_Adoption
	 */
	protected function new_adoption(): App_Account_Adoption {

		return new Constant_Contact_Account_Adoption();
	}
}
