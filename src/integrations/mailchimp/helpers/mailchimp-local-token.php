<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use RuntimeException;
use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;

/**
 * The `/v2` Mailchimp sign-in, as core's route helpers see it. Mailchimp signs in
 * on `/v2` only and its tokens never expire, so the sign-in stays: nothing
 * registers the gate that would delete it ({@see Mailchimp_Integration::register_hooks()}).
 * What a read compares on both paths is the account's audiences.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_Local_Token extends App_V3_Route_Local_Token {

	/** The released actions. */
	const ACTION_CODES = array(
		'MCHIMPAUDIENCEADDAUSER',
		'MCHIMPAUDIENCEADDUSERNOTE',
		'MCHIMPAUDIENCEADDUSERTAG',
		'MCHIMPAUDIENCEREMOVEUSERTAG',
		'MCHIMPAUDIENCEUNSUBSCRIBEAUSER',
		'MC_EVERYONE_ADD_CONTACT',
		'MC_EVERYONE_CONTACT_REMOVE',
		'MC_EVERYONE_USER_ADD_TAG',
		'MC_EVERYONE_USER_REMOVE_TAG',
		'MC_EVERYONE_USER_ADD_NOTE',
		'MCHIMPCAMPAIGNCREATEANDSEND',
	);

	/** The one resource read. */
	private const AUDIENCES = 'audiences';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * @return array<string, string>
	 */
	public function live_resources(): array {

		return array( self::AUDIENCES => esc_html_x( 'Mailchimp audiences', 'Mailchimp', 'uncanny-automator' ) );
	}

	/**
	 * The account's audiences, each id with its name, read on one path.
	 *
	 * @param string $resource_id The resource.
	 * @param bool   $v3          Whether the read goes to `/v3`.
	 *
	 * @return array{audiences: array<string, string>}
	 * @throws RuntimeException When asked for anything else.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		if ( self::AUDIENCES !== $resource_id ) {
			throw new RuntimeException( 'Mailchimp reads only its audiences.' );
		}

		$lists = $this->caller()->on_route(
			$v3,
			static function ( Mailchimp_Api_Caller $api ): array {
				return $api->get_lists();
			}
		);

		$audiences = array();
		foreach ( $lists as $list ) {
			if ( is_array( $list ) && is_scalar( $list['id'] ?? null ) ) {
				$audiences[ (string) $list['id'] ] = is_scalar( $list['name'] ?? null ) ? (string) $list['name'] : '';
			}
		}
		ksort( $audiences, SORT_STRING );

		return array( self::AUDIENCES => $audiences );
	}
}
