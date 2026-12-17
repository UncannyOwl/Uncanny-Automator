<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

/**
 * Trait Mailchimp_Trigger_Audience
 *
 * Provides common audience selection options and validation for Mailchimp triggers.
 *
 * @package Uncanny_Automator\Integrations\Mailchimp
 */
trait Mailchimp_Trigger_Audience {

	/**
	 * Get audience selector options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code'     => $this->get_trigger_meta(),
				'label'           => esc_html_x( 'Audience', 'Mailchimp', 'uncanny-automator' ),
				'input_type'      => 'select',
				'required'        => true,
				'relevant_tokens' => array(),
				'options'         => array(),
				'remote_data'     => $this->helpers->remote_data_load_config( 'trigger_audiences' ),
			),
		);
	}

	/**
	 * Validate the trigger.
	 *
	 * Returns true if the audience id matches the webhook data, or if audience is set to 'Any' (-1): from the
	 * hand-pasted webhook as released, and from the platform only for an audience "Any audience" covers
	 * ({@see Mailchimp_Audiences::covers_any()}).
	 *
	 * @param array $trigger   The trigger data.
	 * @param array $hook_args Mailchimp's body, and from the platform its event id and connection.
	 *
	 * @return bool True if trigger should fire, false otherwise.
	 */
	public function validate( $trigger, $hook_args ) {
		if ( ! is_array( $hook_args ) || empty( $hook_args ) ) {
			return false;
		}

		$event = $hook_args[0];

		if ( ! is_array( $event ) || empty( $event['data']['list_id'] ) ) {
			return false;
		}

		$selected_audience = $trigger['meta'][ $this->get_trigger_meta() ] ?? 0;
		$webhook_list_id   = $event['data']['list_id'];

		if ( $selected_audience === $webhook_list_id ) {
			return true;
		}

		// -1 means "Any audience" was selected.
		return is_scalar( $selected_audience ) && '-1' === (string) $selected_audience && self::any_audience_covers( $hook_args, $webhook_list_id );
	}

	/**
	 * Whether "Any audience" runs for a delivery: always from the hand-pasted webhook, which passes no connection;
	 * from the platform only for an audience it covers.
	 *
	 * @since 8.3.0
	 *
	 * @param array  $hook_args Mailchimp's body, and from the platform its event id and connection.
	 * @param string $list_id   The event's audience.
	 *
	 * @return bool
	 */
	protected static function any_audience_covers( $hook_args, $list_id ) {
		$connection_id = $hook_args[2] ?? null;
		if ( ! is_string( $connection_id ) || '' === $connection_id ) {
			return true;
		}

		return Mailchimp_Audiences::covers_any( $connection_id, $list_id );
	}
}
