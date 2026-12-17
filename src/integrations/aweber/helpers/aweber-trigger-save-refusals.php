<?php
/**
 * AWeber Trigger Save Refusals
 *
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator\Integrations\Aweber;

/**
 * Refuses to save, or publish, AWeber's subscriber triggers with a typed list
 * that is no list UUID. A webhook names a list by its UUID, never by the
 * integer list id the actions use or by its name, so such a value would save a
 * trigger that watches nothing. The builder's save, the Agent's save tools and
 * every other trigger save ask through `automator_item_save_refusals`, and a
 * recipe's publish asks the same of each live trigger (Slack's and Google
 * Sheets' shape). A missing value is the field checks' job, never refused here.
 *
 * @since 8.3.0
 */
final class Aweber_Trigger_Save_Refusals {

	/**
	 * Listen to the save check of every trigger and action.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'automator_item_save_refusals', array( $this, 'refuse' ), 10, 4 );
	}

	/**
	 * The refusals a save already has, plus AWeber's for its trigger.
	 *
	 * @param mixed  $refusals  Option code => message.
	 * @param string $item_type 'trigger' or 'action'.
	 * @param string $item_code The item's code.
	 * @param mixed  $values    The field values the save would store.
	 *
	 * @return mixed
	 */
	public function refuse( $refusals, $item_type, $item_code, $values ) {
		if ( 'trigger' !== $item_type || ! in_array( $item_code, array( 'AWEBER_SUBSCRIBER_ADDED_TO_LIST', 'AWEBER_SUBSCRIBER_UNSUBSCRIBED_FROM_LIST' ), true ) || ! is_array( $refusals ) || ! is_array( $values ) ) {
			return $refusals;
		}

		$list = Aweber_App_Helpers::trigger_list( array( 'meta' => $values ) );
		if ( '' === $list || '-1' === $list || '' !== Aweber_Target_Shape::uuid( $list ) ) {
			return $refusals;
		}

		$refusals['AWEBER_LIST'] = wp_specialchars_decode( self::message(), ENT_QUOTES );

		return $refusals;
	}

	/**
	 * Why a typed list is refused.
	 *
	 * @return string Escaped.
	 */
	public static function message() {
		return esc_html_x( "Enter the list's UUID (like 7e1c2d3b-4a59-4687-8695-a4b3c2d1e0f0), not its list ID or name: AWeber names a list by its UUID when a subscriber joins it.", 'AWeber', 'uncanny-automator' );
	}
}
