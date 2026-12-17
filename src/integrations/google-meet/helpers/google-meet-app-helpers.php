<?php
/**
 * Google Meet App Helpers
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Meet;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Infrastructure\Connections\External_User;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Connections_Api;
use Uncanny_Automator\App_Integrations\App_Helpers;
use Uncanny_Automator\Recipe\App_Trigger;

use function Uncanny_Automator\App\Infrastructure\automator_connection_registry;

/**
 * Class Google_Meet_App_Helpers
 *
 * @property Google_Meet_Api_Caller $api
 *
 * @package Uncanny_Automator\Integrations\Google_Meet
 *
 * @since 8.3.0
 */
class Google_Meet_App_Helpers extends App_Helpers {

	/**
	 * The trigger intent: its connection is the one the Meet triggers watch. The
	 * triggers run for every meeting the account owns, so an event another
	 * account's connection delivered would otherwise run them
	 * ({@see App_Helpers::delivered_on_trigger_connection()}).
	 *
	 * @since 8.3.0
	 *
	 * @return Google_Meet_Trigger_Intent
	 */
	protected function new_trigger_intent() {
		return new Google_Meet_Trigger_Intent();
	}

	/**
	 * The connected Google account as the settings page shows it: its name,
	 * address and photo.
	 *
	 * The platform describes the account beside every connection it answers
	 * (`external_user_label`, the address; `external_user_name`;
	 * `external_user_avatar_url`), and connection sync keeps that in the row.
	 * A row that knows the address is read as it is (a name or photo the
	 * platform does not know is ''). A row without the address is completed
	 * once from the platform's list of this site's connections: a sign-in
	 * writes its row before the list is synced. Google Meet has no account route
	 * of its own.
	 *
	 * Kept with the connection it describes, and read again once another connection is the default.
	 * Kept for 7 days, like every app's account info
	 * ({@see App_Helpers::clear_account_info_cache()} forgets it on
	 * disconnect). The connection's own
	 * `label` is never the address: the platform names every new connection
	 * "New connection".
	 *
	 * @return array{name: string, email: string, avatar_url: string}|array{} Empty while the address is unknown.
	 */
	public function get_account_info() {
		$connection = automator_connection_registry()->get_default( (string) $this->get_integration() );

		if ( null === $connection ) {
			return array();
		}

		// What was cached for another connection (an account revoked, then a sign-in as another) is that account's.
		$cached = get_transient( $this->get_account_info_transient_key() );

		if ( is_array( $cached ) && '' !== (string) ( $cached['email'] ?? '' ) && $connection->connection_id() === $this->account_info_connection_id() ) {
			return $cached;
		}

		$account = External_User::from_fields( $connection->metadata() );

		if ( '' === $account->label() ) {
			$account = $this->listed_account( $connection->connection_id() )->completed_by( $account );
		}

		if ( '' === $account->label() ) {
			return array();
		}

		$info = array(
			'name'       => $account->name(),
			'email'      => $account->label(),
			'avatar_url' => $account->avatar_url(),
		);

		$this->remember_account_info( $info, $connection->connection_id(), 7 * DAY_IN_SECONDS );

		return $info;
	}

	/**
	 * Whether a value is a meeting code, such as `abc-mnop-xyz`. Google's codes
	 * are not case sensitive, so `ABC-MNOP-XYZ` is one too.
	 *
	 * @param string $value A trimmed field value.
	 *
	 * @return bool
	 */
	public function is_meeting_code( $value ) {
		return 1 === preg_match( '/^[a-z]+-[a-z]+-[a-z]+$/i', (string) $value );
	}

	/**
	 * Whether a value is a link rather than a meeting's ID or code: it names a
	 * scheme (`https://…`) or starts with Google Meet's address.
	 *
	 * @param string $value A trimmed field value.
	 *
	 * @return bool
	 */
	public function is_link( $value ) {
		return 1 === preg_match( '~^(?:[a-z][a-z0-9+.-]*://|meet\.google\.com/)~i', (string) $value );
	}

	/**
	 * A meeting as a site owner pasted it, cleaned the way the platform takes
	 * it: trimmed; a link without its query string, fragment or trailing slash
	 * (a copied link often carries `?authuser=0`); a Meet link as
	 * `https://meet.google.com/{code}`, the only form the platform takes, so one
	 * copied from a calendar without its `https://` works too; a code, and a
	 * Meet link, in lower case. Google's codes and addresses are not case sensitive, so
	 * nothing changes meaning. A Meeting ID is case sensitive and is kept as
	 * it is.
	 *
	 * @param string $value The field's value.
	 *
	 * @return string
	 */
	public function meeting_value( $value ) {
		$value = trim( (string) $value );

		if ( $this->is_link( $value ) ) {
			$value = rtrim( (string) preg_replace( '/[?#].*$/s', '', $value ), '/' );

			if ( 1 === preg_match( '~^(?:https?://)?meet\.google\.com/([a-z]+-[a-z]+-[a-z]+)$~i', $value, $match ) ) {
				return 'https://meet.google.com/' . strtolower( $match[1] );
			}

			return $value;
		}

		return $this->is_meeting_code( $value ) ? strtolower( $value ) : $value;
	}

	/**
	 * A time Google gives (RFC 3339), in the site's date and time format; ''
	 * when there is none, and the value as it is when it can't be read as a
	 * time.
	 *
	 * @param mixed $value The time, or null.
	 *
	 * @return string
	 */
	public function date_time_text( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';

		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return $value;
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Whether the Meet triggers run: the platform takes
	 * Meet's subscription tuples (a trigger intent version above 0), and the
	 * site turned on Enable triggers on the Google Meet settings page, which
	 * subscribes the connection to the live triggers' events. The switch is
	 * stored as 'on'/'off' as well as booleans, as App_Webhooks stores it.
	 *
	 * @return bool
	 */
	public function triggers_enabled() {
		return 0 < ( new Capability_Discovery() )->trigger_intent_version( 'google_meet' )
			&& filter_var( automator_get_option( 'automator_google_meet_triggers_enabled', false ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * The key that makes a Meet trigger run's credit charge count once: the
	 * platform's event id, which a redelivery repeats, then the recipe and the
	 * trigger. Null, so the charge goes without a key, when one of them is
	 * missing. The id is opaque: 64 lowercase hex characters the platform
	 * makes for this license's watch of the account, so the same meeting's
	 * event has another id on another license's site. Only its form is
	 * checked; the site never makes one.
	 *
	 * @param mixed $event_id   The event id the fanout passed.
	 * @param mixed $recipe_id  The recipe.
	 * @param mixed $trigger_id The trigger.
	 *
	 * @return string|null
	 */
	public function event_charge_key( $event_id, $recipe_id, $trigger_id ) {
		return App_Trigger::platform_event_charge_key( $event_id, $recipe_id, $trigger_id );
	}

	/**
	 * The platform connection the site uses now, by id: its default Google Meet
	 * connection. '' while the site holds none.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	public function connection_in_use_id() {
		$connection = automator_connection_registry()->get_default( 'google_meet' );

		return null !== $connection ? $connection->connection_id() : '';
	}

	/**
	 * The account as the platform's list describes the connection; nothing
	 * known when the list cannot be read or does not name it.
	 *
	 * @param string $connection_id The connection.
	 *
	 * @return External_User
	 */
	private function listed_account( $connection_id ) {
		$list = ( new Platform_Connections_Api() )->list_connections();

		if ( $list->is_ok() ) {
			foreach ( $list->connections() as $connection ) {
				if ( $connection_id === $connection->connection_id() ) {
					return $connection->external_user();
				}
			}
		}

		return External_User::from_fields( array() );
	}
}
