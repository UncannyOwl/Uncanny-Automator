<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\License;

/**
 * What the customer is shown for a `402` from the platform — the one copy of
 * that rule, for `/v2` and `/v3` alike.
 *
 * Both surfaces run the same license and credit check, in the same order,
 * with the same messages (platform answers contract 4.4), so they show the
 * same thing: the free account's credit-limit refusal becomes the upgrade
 * message (its `{{automator_upgrade_link}}` is filled in by as_html() or as_text()
 * wherever the message is shown), and
 * every other 402 — a license that is expired, disabled, not valid — is shown
 * as the platform words it.
 *
 * The contract gives both refusals one type (`402 INSUFFICIENT_PRIVILEGES`).
 * On `/v2` the credit-limit refusal is the one whose text names the upgrade
 * (is_credit_limit(), Api_Server); on `/v3` it is the one whose `error.reason`
 * is `credits_exhausted` (Platform_Failure_Message). Both show CREDIT_LIMIT,
 * so the two surfaces can never drift apart.
 *
 * @since 8.0.0
 */
final class Payment_Required_Message {

	/**
	 * Shown for the free account's credit-limit refusal. Frozen: `/v2` has
	 * thrown these bytes since before this class existed.
	 */
	public const CREDIT_LIMIT = 'Credit required for action/trigger. Current credits: 0. {{automator_upgrade_link}}.';

	/**
	 * Where the upgrade link goes. The run details link this address and no other,
	 * so the `UPGRADE_URL` in their message component must be the same.
	 *
	 * @since 8.3.0
	 */
	public const UPGRADE_URL = 'https://automatorplugin.com/pricing/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=recipe-log&utm_campaign=upgrade-to-pro';

	/**
	 * What CREDIT_LIMIT carries in place of the link.
	 */
	private const UPGRADE_PLACEHOLDER = '{{automator_upgrade_link}}';

	/**
	 * The words that mark the platform's credit-limit refusal.
	 */
	private const CREDIT_LIMIT_MARKER = 'Upgrade to Uncanny Automator Pro';

	/**
	 * Whether a 402's description is the free account's credit-limit refusal.
	 *
	 * @param string $description The platform's description.
	 *
	 * @return bool
	 */
	public static function is_credit_limit( string $description ): bool {
		return false !== strpos( $description, self::CREDIT_LIMIT_MARKER );
	}

	/**
	 * A message with its upgrade link as an anchor, for a page that prints HTML.
	 *
	 * @since 8.3.0
	 *
	 * @param string $message The message.
	 *
	 * @return string
	 */
	public static function as_html( string $message ): string {
		return str_replace(
			self::UPGRADE_PLACEHOLDER,
			sprintf( '<a target="_blank" href="%1$s" title="%2$s">%2$s</a>', self::UPGRADE_URL, self::upgrade_words() ),
			$message
		);
	}

	/**
	 * A message with its upgrade link as words and an address, for plain text.
	 *
	 * @since 8.3.0
	 *
	 * @param string $message The message.
	 *
	 * @return string
	 */
	public static function as_text( string $message ): string {
		return str_replace(
			self::UPGRADE_PLACEHOLDER,
			html_entity_decode( self::upgrade_words(), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . ': ' . self::UPGRADE_URL,
			$message
		);
	}

	/**
	 * The link's words, escaped for HTML.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	private static function upgrade_words(): string {
		return esc_html__( 'Please upgrade for unlimited app credits', 'uncanny-automator' );
	}
}
