<?php

namespace Uncanny_Automator\Integrations\Mailchimp;

/**
 * What the three triggers only the platform delivers share: the audience
 * field ("Any audience" first), a run only for their own event on the picked
 * audience, a token for every member of the event's body (the contract's
 * section 4), and one charge per delivered event. The hook carries Mailchimp's
 * body as the hand-pasted webhook did (`{type, fired_at, data}`), then the
 * platform's event id and the connection ({@see Mailchimp_Event_Fanout}).
 *
 * A contact event never binds a WordPress user: each trigger is anonymous, and
 * the contact's email is a token.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Mailchimp_App_Helpers $helpers
 */
trait Mailchimp_Platform_Trigger {

	/**
	 * Mailchimp's event type this trigger runs for, e.g. `profile`.
	 *
	 * @return string
	 */
	abstract protected function event_type();

	/**
	 * The tokens of the event's own members, by token id: name and type.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	abstract protected function event_tokens();

	/**
	 * The value of each of the event's own tokens.
	 *
	 * @param array $data Mailchimp's `data`.
	 *
	 * @return array<string, string>
	 */
	abstract protected function event_token_values( array $data );

	/**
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
	 * The event's tokens, and the audience's merge fields for a contact event on a picked audience.
	 *
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens so far.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		$defined = array(
			'AUDIENCE_ID' => array(
				'name' => esc_html_x( 'Audience ID', 'Mailchimp', 'uncanny-automator' ),
				'type' => 'text',
			),
			'FIRED_AT'    => array(
				'name' => esc_html_x( 'Date and time (UTC)', 'Mailchimp', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
		foreach ( $this->event_tokens() as $id => $token ) {
			$defined[ $id ] = array(
				'name' => $token[0],
				'type' => $token[1],
			);
		}
		foreach ( $this->merge_field_tokens( $trigger ) as $id => $name ) {
			$defined[ $id ] = array(
				'name' => $name,
				'type' => 'text',
			);
		}

		$out = array();
		foreach ( $defined as $id => $token ) {
			$out[ $id ] = array(
				'tokenId'         => $id,
				'tokenName'       => $token['name'],
				'tokenType'       => $token['type'],
				'tokenIdentifier' => $this->get_trigger_code(),
			);
		}

		return array_merge( $tokens, $out );
	}

	/**
	 * Its own event on the picked audience, or on an audience "Any audience" covers
	 * ({@see Mailchimp_Audiences::covers_any()}).
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args Mailchimp's body, the event id and the connection.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {
		$body    = $hook_args[0] ?? null;
		$list_id = is_array( $body ) && is_array( $body['data'] ?? null ) && is_string( $body['data']['list_id'] ?? null ) ? $body['data']['list_id'] : '';
		if ( '' === $list_id || $this->event_type() !== ( $body['type'] ?? null ) ) {
			return false;
		}

		$picked = isset( $trigger['meta'][ $this->get_trigger_meta() ] ) && is_scalar( $trigger['meta'][ $this->get_trigger_meta() ] ) ? (string) $trigger['meta'][ $this->get_trigger_meta() ] : '';

		if ( $picked === $list_id ) {
			return true;
		}

		return '-1' === $picked && is_string( $hook_args[2] ?? null ) && Mailchimp_Audiences::covers_any( $hook_args[2], $list_id );
	}

	/**
	 * Every member of the event's body as its token.
	 *
	 * @param array $completed_trigger The trigger.
	 * @param array $hook_args         Mailchimp's body, the event id and the connection.
	 *
	 * @return array<string, string>
	 */
	public function hydrate_tokens( $completed_trigger, $hook_args ) {
		$body = is_array( $hook_args[0] ?? null ) ? $hook_args[0] : array();
		$data = is_array( $body['data'] ?? null ) ? $body['data'] : array();

		$values = array(
			'AUDIENCE_ID' => self::text( $data['list_id'] ?? '' ),
			'FIRED_AT'    => self::text( $body['fired_at'] ?? '' ),
		);
		foreach ( is_array( $data['merges'] ?? null ) ? $data['merges'] : array() as $tag => $value ) {
			if ( is_string( $tag ) && 'GROUPINGS' !== $tag ) {
				$values[ 'MERGE_' . $tag ] = self::text( $value );
			}
		}

		return array_merge( $values, $this->event_token_values( $data ) );
	}

	/**
	 * The platform event, this recipe and this trigger: a redelivered event is charged once.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args Mailchimp's body, the event id and the connection.
	 *
	 * @return string|null
	 */
	protected function charge_key( $trigger, $hook_args ) {
		return self::platform_event_charge_key( $hook_args[1] ?? null, $this->recipe_id, $trigger['ID'] ?? null );
	}

	/**
	 * A merge field's token for each of the picked audience's merge fields, on a contact event. None for "Any
	 * audience" or a campaign, or when the audience's fields can't be read.
	 *
	 * @param array $trigger The trigger.
	 *
	 * @return array<string, string> Name by token id.
	 */
	private function merge_field_tokens( $trigger ) {
		$list_id = isset( $trigger['meta'][ $this->get_trigger_meta() ] ) && is_scalar( $trigger['meta'][ $this->get_trigger_meta() ] ) ? (string) $trigger['meta'][ $this->get_trigger_meta() ] : '';
		if ( 'campaign' === $this->event_type() || 'cleaned' === $this->event_type() || 1 !== preg_match( Mailchimp_Target_Shape::LIST_ID_PATTERN, $list_id ) ) {
			return array();
		}

		try {
			$fields = $this->helpers->get_merge_fields( $list_id );
		} catch ( \Exception $e ) {
			return array();
		}

		$tokens = array();
		foreach ( (array) $fields as $field ) {
			if ( is_array( $field ) && is_string( $field['tag'] ?? null ) && '' !== $field['tag'] ) {
				$tokens[ 'MERGE_' . $field['tag'] ] = is_string( $field['name'] ?? null ) && '' !== $field['name'] ? $field['name'] : $field['tag'];
			}
		}

		return $tokens;
	}

	/**
	 * A member as text: a string as sent; an object (a filled ADDRESS) joined with ", "; a nested list empty.
	 *
	 * @param mixed $value The member.
	 *
	 * @return string
	 */
	protected static function text( $value ) {
		if ( is_scalar( $value ) ) {
			return (string) $value;
		}
		if ( ! is_array( $value ) || array() === $value || is_array( reset( $value ) ) ) {
			return '';
		}

		return implode( ', ', array_filter( array_map( array( self::class, 'text' ), $value ), 'strlen' ) );
	}
}
