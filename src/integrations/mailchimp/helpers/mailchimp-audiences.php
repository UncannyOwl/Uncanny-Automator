<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * What the site knows of the audiences the platform connection reaches: the
 * last `list-audiences` answer on `/v3`, with each audience's
 * `has_site_webhook` (the contract's section 2). Every `/v3` read of the
 * audience list records it ({@see Mailchimp_Api_Caller::get_lists()}), so the
 * settings page load and a picker's refresh keep it current; an audience made
 * in Mailchimp later joins at the next read.
 *
 * `has_site_webhook` is kept as the platform said it: true (this site's
 * hand-pasted webhook is on the audience), false (it is not), or null (not
 * known: Mailchimp did not answer that audience's webhooks read in time).
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_Audiences {

	/** The option the last list is kept in; disconnect deletes it with the other `automator_mailchimp_` options. */
	const OPTION = 'automator_mailchimp_audience_list';

	/**
	 * Keep a `/v3` `list-audiences` answer for the connection it was read on.
	 *
	 * @param string $connection_id The connection the read went on.
	 * @param mixed  $lists         The answer's `data.lists`.
	 *
	 * @return void
	 */
	public static function record( $connection_id, $lists ) {
		if ( ! is_string( $connection_id ) || '' === $connection_id || ! is_array( $lists ) ) {
			return;
		}

		$names   = array();
		$webhook = array();
		foreach ( $lists as $list ) {
			$id = is_array( $list ) && is_scalar( $list['id'] ?? null ) ? (string) $list['id'] : '';
			if ( 1 !== preg_match( Mailchimp_Target_Shape::LIST_ID_PATTERN, $id ) ) {
				continue;
			}
			$names[ $id ]   = is_scalar( $list['name'] ?? null ) ? (string) $list['name'] : $id;
			$has            = $list['has_site_webhook'] ?? null;
			$webhook[ $id ] = is_bool( $has ) ? $has : null;
		}

		// Once an audience held the site's webhook on this connection it stays held: the owner deletes the webhook when
		// the settings page says it is no longer used, and "Any audience" must keep watching that audience. The held
		// list is read and written under the option's lock, from the stored value and never from a failed read.
		try {
			( new Locked_Option_Change() )->change(
				self::OPTION,
				static function ( $stored ) use ( $connection_id, $names, $webhook ) {
					$held = array();
					if ( is_array( $stored ) && ( $stored['connection'] ?? '' ) === $connection_id && is_array( $stored['held'] ?? null ) ) {
						$held = $stored['held'];
					}
					foreach ( array_keys( $webhook, true, true ) as $id ) {
						$held[ (string) $id ] = true;
					}

					return array(
						'connection' => $connection_id,
						'audiences'  => $names,
						'webhook'    => $webhook,
						'held'       => $held,
						'read_at'    => time(),
					);
				},
				array(),
				false,
				false
			);
		} catch ( \RuntimeException $error ) {
			// The stored list was unreadable or busy: nothing is written, so the audiences it held stay held, and
			// the next read of the audiences records them again.
			unset( $error );
		}
	}

	/**
	 * The kept list, when it was read on this connection.
	 *
	 * @param string $connection_id The connection the site uses now.
	 *
	 * @return array{audiences: array<string, string>, webhook: array<string, bool|null>, held: array<string, true>, read_at: int}|null Null when none was read on it.
	 */
	public static function kept( $connection_id ) {
		$kept = automator_get_option( self::OPTION, array() );

		if ( ! is_array( $kept ) || '' === (string) $connection_id || ( $kept['connection'] ?? '' ) !== $connection_id ) {
			return null;
		}

		return array(
			'audiences' => is_array( $kept['audiences'] ?? null ) ? $kept['audiences'] : array(),
			'webhook'   => is_array( $kept['webhook'] ?? null ) ? $kept['webhook'] : array(),
			'held'      => is_array( $kept['held'] ?? null ) ? $kept['held'] : array(),
			'read_at'   => (int) ( $kept['read_at'] ?? 0 ),
		);
	}

	/**
	 * The audiences "Any audience" stands for, and the released "email changed", which picks none (the lead's rule,
	 * 2026-12-08): the audiences holding this site's hand-pasted webhook, or that held it at an earlier read on this
	 * connection (the owner deletes it once the audience moved), when any does; on a site where none does,
	 * every audience the account holds; nothing while an audience's answer is not known and none is known to hold it,
	 * since that audience may hold it.
	 *
	 * @param string $connection_id The connection the site uses now.
	 *
	 * @return string[] Audience ids, in the list's order.
	 */
	public static function any( $connection_id ) {
		$kept = self::kept( $connection_id );
		if ( null === $kept ) {
			return array();
		}

		// Holding now, or held at an earlier read and still in the account.
		$holding = array();
		foreach ( array_keys( $kept['audiences'] ) as $id ) {
			if ( true === ( $kept['webhook'][ $id ] ?? null ) || isset( $kept['held'][ (string) $id ] ) ) {
				$holding[] = (string) $id;
			}
		}
		if ( array() !== $holding ) {
			return $holding;
		}

		if ( in_array( null, $kept['webhook'], true ) ) {
			return array();
		}

		return array_map( 'strval', array_keys( $kept['audiences'] ) );
	}

	/**
	 * Whether a platform delivery on an audience runs an "Any audience" trigger (and the released "email changed"):
	 * only when the audience is one {@see self::any()} names now, whichever recipe made the platform watch it. A
	 * recipe that picks another audience doesn't widen "Any audience".
	 *
	 * @param string $connection_id The connection the delivery came on.
	 * @param string $list_id       The event's audience.
	 *
	 * @return bool
	 */
	public static function covers_any( $connection_id, $list_id ) {
		return in_array( (string) $list_id, self::any( (string) $connection_id ), true );
	}

	/**
	 * The audiences holding this site's hand-pasted webhook, as last read.
	 *
	 * @param string $connection_id The connection the site uses now.
	 *
	 * @return string[]
	 */
	public static function with_site_webhook( $connection_id ) {
		$kept = self::kept( $connection_id );

		return null === $kept ? array() : array_map( 'strval', array_keys( $kept['webhook'], true, true ) );
	}

	/**
	 * Whether an audience may hold this site's hand-pasted webhook: true or not known. Unknown when never read.
	 *
	 * @param string $connection_id The connection the site uses now.
	 * @param string $list_id       The audience.
	 *
	 * @return bool
	 */
	public static function may_hold_site_webhook( $connection_id, $list_id ) {
		$kept = self::kept( $connection_id );
		if ( null === $kept || ! array_key_exists( (string) $list_id, $kept['webhook'] ) ) {
			return true;
		}

		return false !== $kept['webhook'][ (string) $list_id ];
	}
}
