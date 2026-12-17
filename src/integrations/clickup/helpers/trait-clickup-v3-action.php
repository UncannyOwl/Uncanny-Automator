<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Writes;

/**
 * What the actions on a route only `/v3` has share: the one write, pinned to `/v3` and sent as JSON
 * ({@see ClickUp_Api_Caller::send_v3_only()}), finished at once or when the platform's job completes; the task
 * picker; and the inputs read and refused before the write (R12), each as the route's rules take it
 * (Automator-Platform `app/Integrations/ClickUp/Http/*Controller.php`, d21ac374b).
 *
 * The action writes `process_job()`, which fills its tokens from the route's answer.
 *
 * @property ClickUp_App_Helpers $helpers
 * @property ClickUp_Api_Caller  $api
 *
 * @since 8.3.0
 */
trait ClickUp_V3_Action {

	use ClickUp_Hierarchy_Options;

	use App_V3_Route_Writes;

	/** A ClickUp task id, as the routes take it; a leading `#` is stripped by the platform. */
	private static $task_id_pattern = '/^#?[0-9A-Za-z_-]{1,64}$/';

	/** Any other ClickUp id (List, Space, comment, checklist, field, template). */
	private static $id_pattern = '/^[0-9A-Za-z_-]{1,64}$/';

	/**
	 * Send the action's one write, and finish the step from the answer, or when the platform's job completes.
	 *
	 * @param string $route       The `/v3` route.
	 * @param array  $body        The route's fields.
	 * @param array  $parsed      The parsed field values.
	 * @param array  $action_data The action data.
	 *
	 * @return bool
	 * @throws \Exception When the platform refuses the call.
	 */
	protected function write_v3( string $route, array $body, array $parsed, array $action_data ): bool {
		$response = $this->api->send_v3_only( $route, $body, $action_data );

		if ( $this->deferred( $response ) ) {
			return true;
		}

		return $this->process_job( is_array( $response ) ? $response : array(), $parsed, $action_data );
	}

	/**
	 * The route's answer: the members under `data`, from a call or a completed job alike.
	 *
	 * @param array $response The answer.
	 *
	 * @return array
	 */
	protected static function answer( array $response ): array {
		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}

	/**
	 * Workspace, Space, Folder and List, then the task in that List (a task ID or a token as a custom value).
	 *
	 * @param string $task_code The task field's option code.
	 *
	 * @return array
	 */
	protected function task_fields( string $task_code = ClickUp_App_Helpers::META_TASK ): array {
		return array(
			$this->get_team_option_config(),
			$this->get_space_option_config(),
			$this->get_folder_option_config(),
			$this->helpers->get_list_option_config(),
			$this->helpers->get_task_option_config( $task_code ),
		);
	}

	/**
	 * A text field's value, refused when it is empty (a blank token included).
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is empty.
	 */
	protected static function required_text( array $parsed, string $code, string $label ): string {
		$value = trim( sanitize_text_field( (string) ( $parsed[ $code ] ?? '' ) ) );

		if ( '' === $value ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: The field's label */
					esc_html_x( '%s is empty. Check the field, or the token it uses.', 'ClickUp', 'uncanny-automator' ),
					esc_html( $label )
				)
			);
		}

		return $value;
	}

	/**
	 * A value ClickUp stores or matches as it is (a custom field's value, a value to find, a file's URL), trimmed and
	 * refused when it is empty. It is not run through sanitize_text_field(), which strips percent-escapes (`%20`),
	 * anything in angle brackets and line breaks, and so changes what reaches ClickUp: the value goes into the JSON
	 * body of a platform call, never into a page.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is empty.
	 */
	protected static function required_as_typed( array $parsed, string $code, string $label ): string {
		$value = self::optional_as_typed( $parsed, $code );

		if ( '' === $value ) {
			return self::required_text( array(), $code, $label );
		}

		return $value;
	}

	/**
	 * {@see required_as_typed()}, '' when it is empty. Text that is not valid UTF-8 reads as empty.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 */
	protected static function optional_as_typed( array $parsed, string $code ): string {
		$value = $parsed[ $code ] ?? '';

		return is_scalar( $value ) ? trim( wp_check_invalid_utf8( (string) $value ) ) : '';
	}

	/**
	 * A comment's text (its line breaks kept), refused when it is empty.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the text is empty.
	 */
	protected static function comment_text( array $parsed, string $label ): string {
		$text = trim( sanitize_textarea_field( (string) ( $parsed['COMMENT_TEXT'] ?? '' ) ) );

		if ( '' === $text ) {
			return self::required_text( array(), 'COMMENT_TEXT', $label );
		}

		return $text;
	}

	/**
	 * A text field's value, '' when it is empty.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 */
	protected static function optional_text( array $parsed, string $code ): string {
		return trim( sanitize_text_field( (string) ( $parsed[ $code ] ?? '' ) ) );
	}

	/**
	 * A ClickUp task id, refused when it is empty or not one.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is not a task id.
	 */
	protected static function task_id( array $parsed, string $code, string $label ): string {
		return self::matching( self::required_text( $parsed, $code, $label ), self::$task_id_pattern, $label );
	}

	/**
	 * A ClickUp id (List, Space, comment, checklist, field, template), refused when it is empty or not one.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is not an id.
	 */
	protected static function clickup_id( array $parsed, string $code, string $label ): string {
		return self::matching( self::required_text( $parsed, $code, $label ), self::$id_pattern, $label );
	}

	/**
	 * A ClickUp Workspace id, refused when it is empty or not one.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is not a Workspace id.
	 */
	protected static function team_id( array $parsed, string $code = ClickUp_App_Helpers::META_TEAM ): string {
		$label = esc_html_x( 'Team', 'ClickUp', 'uncanny-automator' );

		return self::matching( self::required_text( $parsed, $code, $label ), '/^[0-9]{1,20}$/', $label );
	}

	/**
	 * A ClickUp user id, as the routes take it (an integer); null when the field is empty.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return int|null
	 * @throws Action_Error_Exception When the value is not a user id.
	 */
	protected static function user_id( array $parsed, string $code, string $label ) {
		$value = self::optional_text( $parsed, $code );

		return '' === $value ? null : (int) self::matching( $value, '/^[0-9]{1,20}$/', $label );
	}

	/**
	 * ClickUp user ids from a field that takes several (a picker's JSON list, or ids separated by commas).
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return int[]
	 * @throws Action_Error_Exception When a value is not a user id.
	 */
	protected static function user_ids( array $parsed, string $code, string $label ): array {
		$ids = array();

		foreach ( self::values( $parsed, $code ) as $value ) {
			$ids[] = (int) self::matching( $value, '/^[0-9]{1,20}$/', $label );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * ClickUp task ids from a field that takes several.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 * @param string $label  The field's label, for the message.
	 *
	 * @return string[]
	 * @throws Action_Error_Exception When a value is not a task id.
	 */
	protected static function task_ids( array $parsed, string $code, string $label ): array {
		$ids = array();

		foreach ( self::values( $parsed, $code ) as $value ) {
			$ids[] = self::matching( $value, self::$task_id_pattern, $label );
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * The value, refused when it is longer than the route takes.
	 *
	 * @param string $value The value.
	 * @param int    $max   The most characters the route takes.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value is too long.
	 */
	protected static function within( string $value, int $max ): string {
		if ( mb_strlen( $value ) > $max ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: The start of the value, 2: The most characters ClickUp takes */
					esc_html_x( '"%1$s..." is longer than ClickUp takes (%2$d characters).', 'ClickUp', 'uncanny-automator' ),
					esc_html( mb_substr( $value, 0, 40 ) ),
					absint( $max )
				)
			);
		}

		return $value;
	}

	/**
	 * Whether a checkbox or toggle is on.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return bool
	 */
	protected static function checked( array $parsed, string $code ): bool {
		return filter_var( $parsed[ $code ] ?? false, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Yes or No, as every on/off token reads (R23).
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	protected static function yes_no( $value ): string {
		return true === $value || 'true' === $value || 1 === $value || '1' === $value
			? esc_html_x( 'Yes', 'ClickUp', 'uncanny-automator' )
			: esc_html_x( 'No', 'ClickUp', 'uncanny-automator' );
	}

	/**
	 * A value as ClickUp gives it, as text: Yes or No for on/off, a list's items joined with " / ".
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	protected static function value_text( $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? esc_html_x( 'Yes', 'ClickUp', 'uncanny-automator' ) : esc_html_x( 'No', 'ClickUp', 'uncanny-automator' );
		}

		if ( is_array( $value ) ) {
			return implode( ' / ', array_filter( array_map( array( self::class, 'value_text' ), $value ), 'strlen' ) );
		}

		return self::text( $value );
	}

	/**
	 * A scalar as text; '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	protected static function text( $value ): string {
		return is_scalar( $value ) && ! is_bool( $value ) ? (string) $value : '';
	}

	/**
	 * The values of a field that takes several: a picker's JSON list, else text separated by commas.
	 *
	 * @param array  $parsed The parsed field values.
	 * @param string $code   The option code.
	 *
	 * @return string[]
	 */
	private static function values( array $parsed, string $code ): array {
		$raw     = $parsed[ $code ] ?? '';
		$decoded = is_string( $raw ) ? json_decode( $raw, true ) : $raw;
		$list    = is_array( $decoded ) ? $decoded : explode( ',', (string) $raw );
		$values  = array();

		foreach ( $list as $value ) {
			$value = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
			if ( '' !== $value ) {
				$values[] = $value;
			}
		}

		return $values;
	}

	/**
	 * The value, refused when it does not match the pattern.
	 *
	 * @param string $value   The value.
	 * @param string $pattern The pattern.
	 * @param string $label   The field's label, for the message.
	 *
	 * @return string
	 * @throws Action_Error_Exception When the value does not match.
	 */
	private static function matching( string $value, string $pattern, string $label ): string {
		if ( 1 !== preg_match( $pattern, $value ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: 1: The field's label, 2: The value */
					esc_html_x( '%1$s "%2$s" is not a ClickUp ID. Check the field, or the token it uses.', 'ClickUp', 'uncanny-automator' ),
					esc_html( $label ),
					esc_html( $value )
				)
			);
		}

		return $value;
	}
}
