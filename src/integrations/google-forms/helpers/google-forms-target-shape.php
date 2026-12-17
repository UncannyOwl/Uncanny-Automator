<?php
/**
 * Google Forms Target Shape
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A watched form as the platform's `FormsTargetPolicy` takes it: schema 1 and
 * one form, by its id (1 to 128 of `[A-Za-z0-9_-]`), in that order.
 *
 * @since 8.3.0
 */
final class Google_Forms_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'form_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the form.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['form_id'] ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,128}\z/', $values['form_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'form_id'        => $values['form_id'],
		);
	}
}
