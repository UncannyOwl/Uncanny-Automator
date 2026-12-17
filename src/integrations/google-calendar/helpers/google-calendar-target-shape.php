<?php
/**
 * Google Calendar Target Shape
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Calendar;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A watched calendar as the platform's `CalendarTargetConfiguration` takes it:
 * schema 1 and one calendar (1 to 1,024 printable ASCII characters, no space;
 * `primary` for the connected account's own), in that order.
 *
 * @since 8.3.0
 */
final class Google_Calendar_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'calendar_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the calendar.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['calendar_id'] ) || 1 !== preg_match( '/\A[\x21-\x7e]{1,1024}\z/', $values['calendar_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'calendar_id'    => $values['calendar_id'],
		);
	}
}
