<?php

namespace Uncanny_Automator\App_Integrations;

use Uncanny_Automator\Recipe\Log_Properties;

/**
 * Trait Google_Created_Item_Log
 *
 * What a Google app's step that makes something shows in the run's log: the new item's name, ID and link, as
 * Google Meet's "Create a meeting" shows its meeting. The log shows a token's value only where a later step used it,
 * so without these rows a customer checking a run can't tell, or open, what the step made.
 *
 * For an action; each row is named as the token that carries its value, so the log and the token picker use the same
 * words.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
trait Google_Created_Item_Log {

	use Log_Properties;

	/**
	 * Show the item the step made in the run's log, one text row per value, in the order given. A value the answer
	 * left out shows no row, and an answer with none of them shows nothing.
	 *
	 * @param array<string, mixed>  $values The item's values by token ID: its name, ID and link.
	 * @param array<string, string> $labels A row's label by token ID, for a value no token of the step defines; any
	 *                                      other row takes its token's name.
	 *
	 * @return void
	 */
	protected function log_created( array $values, array $labels = array() ) {

		$tokens     = $this->define_tokens();
		$properties = array();

		foreach ( $values as $token => $value ) {
			$label = (string) ( $labels[ $token ] ?? $tokens[ $token ]['name'] ?? '' );
			$value = is_scalar( $value ) ? (string) $value : '';

			if ( '' === $label || '' === $value ) {
				continue;
			}

			$properties[] = array(
				'type'  => 'text',
				'label' => $label,
				'value' => $value,
			);
		}

		if ( array() !== $properties ) {
			$this->set_log_properties( ...$properties );
		}
	}
}
