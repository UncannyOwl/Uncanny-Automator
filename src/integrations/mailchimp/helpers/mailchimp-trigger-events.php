<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

/**
 * The one list of Mailchimp's pushed events and the triggers that read them
 * (the contract's section 4, under Mailchimp's own names).
 *
 * The three released triggers keep their codes, field codes, tokens and hook:
 * `automator_mailchimp_webhook_received_{type}` with Mailchimp's body
 * (`{type, fired_at, data}`), fired by the hand-pasted route or, once the
 * audience moved ({@see Mailchimp_Trigger_Move}), by the platform's delivery.
 * The three new triggers run only from the platform's delivery.
 *
 * @since 8.3.0
 * @package Uncanny_Automator
 */
final class Mailchimp_Trigger_Events {

	/** The released triggers, by the event each reads. */
	const RELEASED = array(
		'subscribe'   => 'ANON_MAILCHIMP_CONTACT_ADDED',
		'unsubscribe' => 'ANON_MAILCHIMP_CONTACT_UNSUBSCRIBED',
		'upemail'     => 'ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED',
	);

	/** The triggers only the platform delivers, by the event each reads. */
	const PLATFORM_ONLY = array(
		'profile'  => 'MAILCHIMP_CONTACT_PROFILE_UPDATED',
		'cleaned'  => 'MAILCHIMP_CONTACT_CLEANED',
		'campaign' => 'MAILCHIMP_CAMPAIGN_SENT_OR_CANCELLED',
	);

	/** The field that holds each trigger's audience; none for the released "email changed". */
	const AUDIENCE_FIELDS = array(
		'ANON_MAILCHIMP_CONTACT_ADDED'         => 'ANON_MAILCHIMP_CONTACT_ADDED_META',
		'ANON_MAILCHIMP_CONTACT_UNSUBSCRIBED'  => 'ANON_MAILCHIMP_CONTACT_UNSUBSCRIBED_META',
		'ANON_MAILCHIMP_CONTACT_EMAIL_CHANGED' => '',
		'MAILCHIMP_CONTACT_PROFILE_UPDATED'    => 'MAILCHIMP_AUDIENCE',
		'MAILCHIMP_CONTACT_CLEANED'            => 'MAILCHIMP_AUDIENCE',
		'MAILCHIMP_CAMPAIGN_SENT_OR_CANCELLED' => 'MAILCHIMP_AUDIENCE',
	);

	/** The member each event always carries (the contract: a delivery missing it is not delivered). */
	const IDENTITY = array(
		'subscribe'   => 'email',
		'unsubscribe' => 'email',
		'profile'     => 'email',
		'cleaned'     => 'email',
		'upemail'     => 'new_email',
		'campaign'    => 'id',
	);

	/**
	 * Every trigger, by the event it reads.
	 *
	 * @return array<string, string>
	 */
	public static function triggers() {
		return array_merge( self::RELEASED, self::PLATFORM_ONLY );
	}

	/**
	 * Whether an event feeds one of the released triggers, the ones that move.
	 *
	 * @param mixed $type The event type.
	 *
	 * @return bool
	 */
	public static function is_released( $type ) {
		return is_string( $type ) && isset( self::RELEASED[ $type ] );
	}

	/**
	 * The field a trigger keeps its audience in, '' when it picks none.
	 *
	 * @param string $code The trigger code.
	 *
	 * @return string
	 */
	public static function audience_field( $code ) {
		return self::AUDIENCE_FIELDS[ $code ] ?? '';
	}

	/**
	 * What names one event on both routes: its audience, type, `fired_at` and the member it always carries. The
	 * hand-pasted copy and the platform's copy of one event carry the same (the contract's section 6).
	 *
	 * @param string $type     The event type.
	 * @param string $list_id  The audience.
	 * @param string $fired_at Mailchimp's `fired_at`.
	 * @param array  $data     Mailchimp's `data`.
	 *
	 * @return string '' when the event can't be named.
	 */
	public static function copy_key( $type, $list_id, $fired_at, array $data ) {
		$member   = self::IDENTITY[ $type ] ?? '';
		$identity = '' !== $member && is_scalar( $data[ $member ] ?? null ) ? strtolower( trim( (string) $data[ $member ] ) ) : '';

		if ( '' === $identity || '' === (string) $list_id || '' === (string) $fired_at ) {
			return '';
		}

		return hash( 'sha256', implode( '|', array( $type, $list_id, $fired_at, $identity ) ) );
	}
}
