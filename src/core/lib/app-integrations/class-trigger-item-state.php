<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * Class Trigger_Item_State
 *
 * The state of a listed item (a spreadsheet, a calendar, a file, a form) as an app's triggers see it, as the Trigger
 * column of the Google settings tables shows it: one word for the state, and the chip that says it. The states, worst
 * first:
 *
 * | State | Chip | Meaning |
 * |---|---|---|
 * | `problem` | error | A live trigger can't watch it, and the owner can fix that (a column name, a pick). |
 * | `paused` | warning | It isn't watched for now, and waiting or the platform fixes that (a revoked connection, a full set, a slow vendor). |
 * | `again` | warning | A sheet linked with the released picker: pick it again to use it in a trigger. |
 * | `setup` | info | Automator is setting it up. |
 * | `watching` | success | Automator watches it. |
 * | `picked` | neutral | Picked to watch; no live trigger uses it yet. |
 * | `off` | neutral | A live trigger uses it, and Enable triggers is off. |
 * | `none` | none | No trigger concerns it. |
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class Trigger_Item_State {

	public const PROBLEM  = 'problem';
	public const PAUSED   = 'paused';
	public const AGAIN    = 'again';
	public const SETUP    = 'setup';
	public const WATCHING = 'watching';
	public const PICKED   = 'picked';
	public const OFF      = 'off';
	public const NONE     = 'none';

	/**
	 * The states by how much attention they need, worst first.
	 */
	private const SEVERITY = array(
		self::PROBLEM,
		self::PAUSED,
		self::AGAIN,
		self::SETUP,
		self::WATCHING,
		self::PICKED,
		self::OFF,
		self::NONE,
	);

	/**
	 * The worse of two states.
	 *
	 * @param string $a A state.
	 * @param string $b Another.
	 *
	 * @return string
	 */
	public static function worse( $a, $b ) {
		$rank_a = array_search( $a, self::SEVERITY, true );
		$rank_b = array_search( $b, self::SEVERITY, true );

		return ( false === $rank_a ? count( self::SEVERITY ) : $rank_a ) <= ( false === $rank_b ? count( self::SEVERITY ) : $rank_b ) ? $a : $b;
	}

	/**
	 * Whether the state asks the owner for something or says the item isn't watched: the group "Needs attention".
	 *
	 * @param string $state A state.
	 *
	 * @return bool
	 */
	public static function needs_attention( $state ) {
		return in_array( $state, array( self::PROBLEM, self::PAUSED ), true );
	}

	/**
	 * The chip of a state: its label and color, or null for a state with no chip.
	 *
	 * @param string $state A state.
	 *
	 * @return array{label: string, color: string}|null
	 */
	public static function chip( $state ) {
		switch ( $state ) {
			case self::PROBLEM:
				return array(
					'label' => esc_html_x( "Can't watch", 'App triggers', 'uncanny-automator' ),
					'color' => 'error',
				);
			case self::PAUSED:
				return array(
					'label' => esc_html_x( 'Not watched', 'App triggers', 'uncanny-automator' ),
					'color' => 'warning',
				);
			case self::AGAIN:
				return array(
					'label' => esc_html_x( 'Pick again', 'App triggers', 'uncanny-automator' ),
					'color' => 'warning',
				);
			case self::SETUP:
				return array(
					'label' => esc_html_x( 'Setting up', 'App triggers', 'uncanny-automator' ),
					'color' => 'info',
				);
			case self::WATCHING:
				return array(
					'label' => esc_html_x( 'Watching', 'App triggers', 'uncanny-automator' ),
					'color' => 'success',
				);
			case self::PICKED:
				return array(
					'label' => esc_html_x( 'Picked', 'App triggers', 'uncanny-automator' ),
					'color' => 'neutral',
				);
			case self::OFF:
				return array(
					'label' => esc_html_x( 'Triggers off', 'App triggers', 'uncanny-automator' ),
					'color' => 'neutral',
				);
		}

		return null;
	}
}
