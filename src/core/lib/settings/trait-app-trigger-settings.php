<?php
namespace Uncanny_Automator\Settings;

use Exception;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Target_Status;
use Uncanny_Automator\App_Integrations\Configured_Target_Trigger_Intent;
use Uncanny_Automator\App_Integrations\Trigger_Item_State;
use Uncanny_Automator\App_Integrations\Trigger_Target_Words;

/**
 * App_Trigger_Settings
 *
 * Enable triggers on the settings page of an app whose platform triggers watch configured targets: the switch, drawn
 * first on the connected panel as a setting row so a long list never pushes it out of sight (the lead, 2026-11-20),
 * with what it does under it. What the platform says about each target a live recipe watches is not drawn here: it is
 * the Trigger column of the app's item list (trigger_item_states(), {@see Google_Resource_Table}).
 *
 * Turning the switch on registers the targets first, and a platform refusal refuses the save, so the switch never
 * says on when the platform did not take the list; a save that turned it on reloads the page and says so in the
 * framework's success alert. Turning it off withdraws the list and never blocks the save.
 *
 * A class that uses this names its intent (trigger_intent()), its sentences and words, the targets its live recipes
 * watch and the line of each, and draws output_trigger_switch() first in its connected main content. Its integration
 * has a webhooks class for the switch's option. While the app's default connection is revoked, every watched target
 * reads as not watched until the app is reconnected, and the platform is not asked for statuses.
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait App_Trigger_Settings {

	/**
	 * The app's triggers register only once its triggers are on, so its page lists them from the items hidden
	 * until then: a disconnected app shows every trigger it will offer.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function lists_items_hidden_by_requirements(): bool {
		return true;
	}

	use Premium_Integration_Webhook_Settings;

	/**
	 * The app's trigger intent, built once.
	 *
	 * @return Configured_Target_Trigger_Intent
	 */
	abstract protected function trigger_intent();

	/**
	 * @return string The alert a save that turned the triggers on shows on the reloaded page.
	 */
	abstract protected function triggers_on_alert();

	/**
	 * Each target the live triggers watch, by client_target_key.
	 *
	 * @return array<string, array>
	 */
	abstract protected function watched_targets();

	/**
	 * The app's words for its watched targets.
	 *
	 * @since 8.3.0
	 *
	 * @return Trigger_Target_Words
	 */
	abstract protected function watched_target_words();

	/**
	 * A watched target's name, as the page shows it.
	 *
	 * @param array $target The target, as watched_targets() gives it.
	 *
	 * @return string
	 */
	abstract protected function watched_target_name( array $target );

	/**
	 * A watched target's line: why it is left out of the list, what the platform's status says, or, while the
	 * platform reports none, what the last sync says.
	 *
	 * @param array                      $target The target, as watched_targets() gives it.
	 * @param Trigger_Target_Status|null $status The platform's status for it, null while it reports none.
	 * @param array                      $last   The last sync's outcome and error type.
	 *
	 * @return string
	 */
	abstract protected function watched_target_line( array $target, $status, array $last );

	/**
	 * The id of the listed item a watched target is about (a spreadsheet's, a calendar's, a file's, a form's): what
	 * ties the target to its row in the app's item list.
	 *
	 * @since 8.3.0
	 *
	 * @param array $target The target, as watched_targets() gives it.
	 *
	 * @return string '' when the target names none.
	 */
	protected function watched_target_item( array $target ) {
		return isset( $target['item'] ) && is_scalar( $target['item'] ) ? (string) $target['item'] : '';
	}

	/**
	 * Register Enable triggers, on a build that offers the app's triggers.
	 *
	 * @return void
	 */
	protected function register_connected_options() {
		$this->register_webhook_options();
	}

	/**
	 * Enable triggers saves the moment it is toggled (the lead, 2026-11-24).
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function switch_saves_on_toggle() {
		return true;
	}

	/**
	 * Off to on registers the watched targets first and a refusal aborts the save. On to off withdraws them and never
	 * blocks the save. A save that turned the switch on, including one whose answer never came, reloads the page,
	 * which draws the watched targets and says so in the framework's success alert. A refused save says only why.
	 *
	 * @param array $response Current response.
	 * @param array $data     Posted data.
	 *
	 * @return array
	 * @throws Exception When the platform cannot or will not take the list.
	 */
	protected function before_save_settings( $response = array(), $data = array() ) {
		$intent = $this->trigger_intent();
		// The stored switch, never the page's: on a site the platform registered as local the page shows it off, yet
		// what the platform was given while it was on still has to be withdrawn.
		$current = $intent->switch_on();
		$posted  = (bool) $this->get_data_option( $this->webhooks->get_webhooks_enabled_option_name(), $data );

		if ( $current && ! $posted ) {
			$intent->turn_off();
		}

		$response = $this->handle_webhook_status_before_save( $response, $data );

		if ( ! $current && $posted ) {
			$intent->turn_on();
			// A reload never shows a response alert.
			unset( $response['alert'] );
			$this->register_success_alert( $this->triggers_on_alert() );
			$response['reload'] = true;
		}

		return $response;
	}

	/**
	 * Whether the page offers the app's triggers: the platform takes them, or Enable triggers is already on and must
	 * stay reachable to turn off. It decides whether Enable triggers is drawn, and what the item lists show of
	 * triggers (the App events column) follows it. A cache that does not show the platform taking them yet is read again
	 * first, at most once every five minutes.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function triggers_offered() {
		$intent = $this->trigger_intent();
		$intent->refresh_availability();

		return $intent->available() || $intent->switch_on();
	}

	/**
	 * Enable triggers, drawn where it can be used: as a setting row, the switch alone.
	 *
	 * @return bool Whether it was drawn.
	 */
	protected function output_trigger_switch() {
		if ( ! $this->triggers_offered() ) {
			return false;
		}

		$this->output_setting_row(
			function () {
				$this->output_enable_webhook_switch();
			}
		);

		return true;
	}

	/**
	 * The items the app's triggers may watch changed on this page (a pick, a removal, a refreshed list): while the
	 * switch is on, the targets are sent again, so a trigger on an item just picked starts by itself. An unchanged list
	 * costs no request.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	protected function watchable_items_changed() {
		$this->trigger_intent()->on_recipe_changed();
	}

	/**
	 * What the app's live triggers say about each item they watch, by item id: the Trigger column and the group an item
	 * sits in. Each live trigger target is tied to its item ({@see watched_target_item()}); an item more than one
	 * target watches (a sheet's tabs) takes the worst of their states.
	 *
	 * While Enable triggers is off only the recipes are read and each item says so; the platform is asked for its
	 * statuses only while the switch is on, and never while the app's default connection is revoked, when every watched
	 * target reads as not watched. A target no list item answers to (a sheet the account has not linked, a file no list
	 * holds any more) is still returned, and its row says so.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array{name: string, kind: string, state: string, lines: array<int, array{0: string, 1: string}>, tooltip: string, recipes: int[], revoked: bool}>
	 */
	protected function trigger_item_states() {
		$targets = $this->watched_targets();
		if ( array() === $targets ) {
			return array();
		}

		$intent  = $this->trigger_intent();
		$on      = $intent->switch_on();
		$revoked = $on && $intent->connection_revoked();
		$words   = $this->watched_target_words();

		$statuses = array();
		$last     = array(
			'outcome'    => '',
			'error_type' => '',
		);
		if ( $on && ! $revoked ) {
			$statuses = $intent->target_statuses();
			$last     = $intent->last_outcome();
		}

		$states = array();
		foreach ( $targets as $key => $target ) {
			$item = $this->watched_target_item( $target );
			$item = '' !== $item ? $item : (string) $key;
			$kind = (string) ( $target['kind'] ?? '' );
			$name = $this->watched_target_name( $target );

			if ( ! isset( $states[ $item ] ) ) {
				$states[ $item ] = array(
					'name'    => $name,
					'kind'    => $kind,
					'state'   => Trigger_Item_State::NONE,
					'lines'   => array(),
					'tooltip' => '',
					'recipes' => array(),
					'revoked' => false,
				);
			}

			$states[ $item ]['recipes'] = array_values( array_unique( array_merge( $states[ $item ]['recipes'], array_map( 'intval', (array) ( $target['recipes'] ?? array() ) ) ) ) );

			if ( ! $on ) {
				$states[ $item ]['state'] = Trigger_Item_State::OFF;
				continue;
			}

			if ( $revoked ) {
				$states[ $item ]['state']   = Trigger_Item_State::PAUSED;
				$states[ $item ]['revoked'] = true;
				$states[ $item ]['tooltip'] = $words->revoked( $kind );
				continue;
			}

			list( $state, $line, $plain ) = $this->classify_watched_target( $target, $statuses[ $key ] ?? null, $last, $words );

			$states[ $item ]['state'] = Trigger_Item_State::worse( $states[ $item ]['state'], $state );
			if ( $plain ) {
				$states[ $item ]['tooltip'] = '' !== $states[ $item ]['tooltip'] ? $states[ $item ]['tooltip'] : $line;
			} elseif ( '' !== $line ) {
				$states[ $item ]['lines'][] = array( $name, $line );
			}
		}

		return $states;
	}

	/**
	 * One watched target's state, the sentence about it, and whether that sentence only says it is watched. A target
	 * the owner can fix (a sheet not picked, a refused column, a file no list holds, a setting on this page it needs
	 * that is off: Slack's listening switches) is a problem; one the site or the
	 * platform leaves out for now (past the limit, waiting on Google, paused on our side) is paused; the platform's
	 * status decides the rest, and a target it reports nothing for is being set up, or a problem after a refused sync.
	 *
	 * @param array                      $target The target, as watched_targets() gives it.
	 * @param Trigger_Target_Status|null $status The platform's status for it.
	 * @param array                      $last   The last sync's outcome and error type.
	 * @param Trigger_Target_Words       $words  The app's words.
	 *
	 * @return array{0: string, 1: string, 2: bool}
	 */
	private function classify_watched_target( array $target, $status, array $last, $words ) {
		$line = (string) $this->watched_target_line( $target, $status, $last );

		foreach ( array( 'not_linked', 'not_picked', 'unlisted', 'refused', 'needs_setting' ) as $problem ) {
			if ( ! empty( $target[ $problem ] ) ) {
				return array( Trigger_Item_State::PROBLEM, $line, false );
			}
		}

		if ( ! empty( $target['over_limit'] ) ) {
			return array( Trigger_Item_State::PAUSED, $line, false );
		}

		if ( null === $status ) {
			$refused = '' !== $words->sync_refusal( (string) $last['outcome'], (string) $last['error_type'] );

			return array( $refused ? Trigger_Item_State::PROBLEM : Trigger_Item_State::SETUP, $line, false );
		}

		switch ( $status->state() ) {
			case Trigger_Target_Status::STATE_WATCHING:
				return array( Trigger_Item_State::WATCHING, $line, '' === $status->reason() && array() === $status->warnings() );
			case Trigger_Target_Status::STATE_STARTING:
				return array( Trigger_Item_State::SETUP, $line, false );
			case Trigger_Target_Status::STATE_WAITING:
				return array( Trigger_Item_State::PAUSED, $line, false );
		}

		return array( Trigger_Target_Status::FIX_PLATFORM === $status->fix() ? Trigger_Item_State::PAUSED : Trigger_Item_State::PROBLEM, $line, false );
	}
}
