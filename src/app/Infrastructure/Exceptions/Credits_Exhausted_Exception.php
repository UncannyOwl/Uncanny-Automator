<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Exceptions;

/**
 * The site's own count of a free account's credits refused a charge: none are left.
 *
 * An Api_Exception like every other refusal, so whatever catches those catches this; its type is what tells it from
 * a license refusal, which the same check can throw.
 *
 * @package Uncanny_Automator\App\Infrastructure\Exceptions
 * @since   8.3.0
 */
final class Credits_Exhausted_Exception extends Api_Exception {
}
