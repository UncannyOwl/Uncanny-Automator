<?php
/**
 * Constant Contact Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` Constant Contact tokens (the option
 * `automator_contant_contact_integration_credentials`), as core's `/v3` route
 * helpers need them seen ({@see \Uncanny_Automator\App_Integrations\App_V3_Route_Helpers}):
 * the caller times its `/v3` calls on this gate's clock.
 *
 * The gate itself is not registered. The take-over spends the tokens (the
 * platform's README: "the tokens it held are spent"), so they are deleted when it
 * lands ({@see Constant_Contact_Account_Adoption::retire_spent_tokens()}), not once
 * reads on both paths agree: a `/v2` read on spent tokens can never pass. Nothing
 * is read on either path.
 *
 * @property Constant_Contact_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class Constant_Contact_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	const ACTION_CODES = array(
		'CREATE_UPDATE_CONTACT',
		'CONTACT_LIST_ADD_TO',
		'CONTACT_TAG_ADD_TO',
		'CONTACT_DELETE',
		'ADD_UPDATE_CONTACT',
	);

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * None: the `/v2` tokens are spent once the take-over landed, so nothing is read on `/v2`.
	 *
	 * @return array<string, string>
	 */
	public function live_resources(): array {

		return array();
	}

	/**
	 * No resource is read.
	 *
	 * @param string $resource_id The resource.
	 * @param bool   $v3          Whether the read goes to `/v3/constant-contact`.
	 *
	 * @return array
	 * @throws RuntimeException Always: Constant Contact reads no resource on the `/v2` tokens it spent.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		throw new RuntimeException( 'Constant Contact reads no resource: its /v2 tokens are spent by the take-over.' );
	}
}
