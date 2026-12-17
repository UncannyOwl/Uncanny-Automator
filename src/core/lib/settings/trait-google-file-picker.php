<?php
namespace Uncanny_Automator\Settings;

use Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Error_Exception;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Response;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Not_Found_Exception;

/**
 * Google_File_Picker
 *
 * Lets a Google app's settings page choose files in a window the Automator App
 * Platform serves on its own address, so no Google token reaches the site or
 * the admin's browser.
 *
 * The page prints the picker element ({@see output_google_file_picker()}). On
 * a click the element opens an empty window, asks the site for a ticket
 * (`picker_ticket`), points the window at the platform's picker page, and asks
 * the site what was picked (`picker_result`) when the window closes or hints
 * that it is done. Both are actions of the integration-settings REST route,
 * which checks the REST nonce and the Automator capability before they run.
 * Each is sent through the integration's own platform caller, so the license
 * headers and the credentials are those of every other call of that surface:
 * `/v2` posts the action in the body, `/v3` serves it as a path of its own.
 *
 * The ticket stays on the site, in a transient bound to the WordPress user and
 * the integration, and is deleted after the final answer. The browser sees it
 * only inside the picker URL it opens. Each ticket is a session of its own,
 * named by an id the site makes (never the ticket): `picker_ticket` answers the
 * id, and `picker_result` reads only the session it names, so two pickers on
 * one page, or one page in two tabs, never read each other's ticket.
 *
 * A settings class that uses this declares what it lets the admin pick
 * ({@see google_file_picker_kinds()}) and keeps what was picked
 * ({@see save_google_file_picker_files()}).
 *
 * @package Uncanny_Automator\Settings
 *
 * @since 8.3.0
 */
trait Google_File_Picker {

	/**
	 * What the integration lets the admin pick: each kind, and whether several
	 * files of it may be picked at once.
	 *
	 * Kinds: `spreadsheet`, `document`, `presentation`, `form`, `folder`, `file`.
	 *
	 * @return array<string, bool> For example `array( 'spreadsheet' => true )`.
	 */
	abstract protected function google_file_picker_kinds();

	/**
	 * Keeps what the admin picked.
	 *
	 * @param string $pick    The kind that was picked.
	 * @param array  $files   Each file as Google reports it to the platform: `id`, `name` (plain text), `mime_type` and `url`.
	 * @param array  $binding The connection the picker started with ({@see google_file_picker_binding()}); the pick
	 *                        is that connection's account's, never the default's when another became the default.
	 *
	 * @return bool Whether the settings page reloads to show the pick.
	 * @throws Exception When the pick cannot be kept; the admin sees its message, and asking again may keep it.
	 */
	abstract protected function save_google_file_picker_files( $pick, array $files, array $binding = array() );

	/**
	 * The connection a picker starts with, kept with its ticket: `connection_id` and `identity_id`. The platform
	 * binds a `/v3` ticket to the connection that asked for it, and its result names no account, so the result is
	 * asked for with that connection and filed under its account. Empty for an integration whose ticket names no
	 * connection (`/v2`).
	 *
	 * @since 8.3.0
	 *
	 * @return array{connection_id?: string, identity_id?: string}
	 */
	abstract protected function google_file_picker_binding();

	/**
	 * Whether the site still holds the connection a picker started with, as the same account. A pick whose
	 * connection no longer does is discarded, never filed under another account.
	 *
	 * @since 8.3.0
	 *
	 * @param array $binding What {@see google_file_picker_binding()} gave when the picker started.
	 *
	 * @return bool
	 */
	abstract protected function google_file_picker_binding_holds( array $binding );

	/**
	 * Print the picker button, with its notices below it.
	 *
	 * @param string $pick  The kind to pick; one the integration declares.
	 * @param string $label The button's label.
	 * @param string $hint  Tooltip text over the button, or '' for none.
	 *
	 * @return void
	 */
	protected function output_google_file_picker( $pick, $label, $hint = '' ) {
		$kinds    = (array) $this->google_file_picker_kinds();
		$multiple = true === ( $kinds[ $pick ] ?? false );
		?>
		<uap-d-integrations-google-file-picker
			integration-id="<?php echo esc_attr( $this->get_id() ); ?>"
			pick="<?php echo esc_attr( $pick ); ?>"
			<?php echo $multiple ? 'multiple' : ''; ?>
			<?php echo '' !== $hint ? 'hint="' . esc_attr( $hint ) . '"' : ''; ?>
		><?php echo esc_html( $label ); ?></uap-d-integrations-google-file-picker>
		<?php
	}

	/**
	 * REST action `picker_ticket`: ask the platform for a picker ticket.
	 *
	 * Answers `{ status: 'ready', picker_url, session }`, or
	 * `{ status: 'refused', message }` with the sentence the admin sees. The
	 * `session` names this ticket's session; `picker_result` posts it back.
	 *
	 * @param array $response The framework's default response; not used.
	 * @param array $data     The posted data: `pick` and `multiple`.
	 *
	 * @return array
	 */
	public function handle_picker_ticket( $response = array(), $data = array() ) {

		$pick     = sanitize_key( (string) ( $data['pick'] ?? '' ) );
		$multiple = rest_sanitize_boolean( $data['multiple'] ?? false );
		$kinds    = (array) $this->google_file_picker_kinds();

		if ( ! isset( $kinds[ $pick ] ) || ( $multiple && true !== $kinds[ $pick ] ) ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_plain( esc_html_x( 'This page cannot pick that kind of Google file.', 'Google file picker', 'uncanny-automator' ) ) );
		}

		$binding = $this->google_file_picker_binding_now();

		try {
			$answer = $this->google_file_picker_send(
				array(
					'action'   => 'picker_ticket',
					'pick'     => $pick,
					'multiple' => $multiple ? '1' : '0',
				),
				$binding
			);
		} catch ( Platform_Error_Exception $e ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_platform_message( $e->response() ) );
		} catch ( Exception $e ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_exception_message( $e ) );
		}

		$ticket     = (string) ( $answer['ticket'] ?? '' );
		$picker_url = (string) ( $answer['picker_url'] ?? '' );

		if ( 1 !== preg_match( '/^[A-Za-z0-9._~-]+$/', $ticket ) || ! $this->is_google_file_picker_platform_url( $picker_url ) ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_unexpected_answer_message() );
		}

		$session_id = $this->google_file_picker_new_session_id();

		set_transient(
			$this->google_file_picker_session_key( $session_id ),
			array(
				'ticket'   => $ticket,
				'pick'     => $pick,
				'multiple' => $multiple,
				'binding'  => $binding,
			),
			$this->google_file_picker_session_lifetime()
		);

		return array(
			'status'     => 'ready',
			'picker_url' => $picker_url,
			'session'    => $session_id,
		);
	}

	/**
	 * REST action `picker_result`: ask the platform what was picked, and keep it.
	 *
	 * Answers `{ status: 'pending' | 'cancelled', files: [] }`,
	 * `{ status: 'picked', files, reload }`, or `{ status: 'refused', message }`.
	 * The ticket is forgotten after a final answer (picked and kept, cancelled,
	 * or unknown to the platform); a pending one is kept for the next ask, and so
	 * is a pick that could not be kept, so asking again keeps it. A session
	 * that is not named, or not open for this admin on this page, is the
	 * ran-out answer.
	 *
	 * @param array $response The framework's default response; not used.
	 * @param array $data     The posted data: `session`, as `picker_ticket` answered it. The ticket is the site's own.
	 *
	 * @return array
	 */
	public function handle_picker_result( $response = array(), $data = array() ) {

		$session_id = is_array( $data ) && is_string( $data['session'] ?? null ) ? $data['session'] : '';

		if ( ! $this->is_google_file_picker_session_id( $session_id ) ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_expired_message() );
		}

		$key     = $this->google_file_picker_session_key( $session_id );
		$session = get_transient( $key );

		if ( ! is_array( $session ) || empty( $session['ticket'] ) ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_expired_message() );
		}

		$binding = is_array( $session['binding'] ?? null ) ? $session['binding'] : array();

		if ( ! $this->google_file_picker_binding_holds( $binding ) ) {
			return $this->google_file_picker_discard( $key );
		}

		try {
			$answer = $this->google_file_picker_send(
				array(
					'action' => 'picker_result',
					'ticket' => (string) $session['ticket'],
				),
				$binding
			);
		} catch ( Connection_Not_Found_Exception $e ) {
			return $this->google_file_picker_discard( $key );
		} catch ( Platform_Error_Exception $e ) {
			if ( 404 === $e->response()->status_code() ) {
				delete_transient( $key );
				return $this->google_file_picker_refusal( $this->google_file_picker_expired_message() );
			}
			return $this->google_file_picker_refusal( $this->google_file_picker_platform_message( $e->response() ) );
		} catch ( Exception $e ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_exception_message( $e ) );
		}

		$status = (string) ( $answer['status'] ?? '' );

		if ( 'pending' === $status ) {
			return array(
				'status' => 'pending',
				'files'  => array(),
			);
		}

		if ( 'cancelled' === $status ) {
			delete_transient( $key );
			return array(
				'status' => 'cancelled',
				'files'  => array(),
			);
		}

		if ( 'picked' !== $status ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_unexpected_answer_message() );
		}

		return $this->google_file_picker_keep( $key, $session, $answer['files'] ?? array() );
	}

	/**
	 * Keep a pick: the files Google confirmed, of the kind that was asked for.
	 *
	 * @param string $key     The session's transient key.
	 * @param array  $session The session: `ticket`, `pick`, `multiple`.
	 * @param mixed  $listed  The platform's `files`.
	 *
	 * @return array The answer for the browser.
	 */
	private function google_file_picker_keep( $key, array $session, $listed ) {

		$pick  = (string) ( $session['pick'] ?? '' );
		$files = array();

		foreach ( (array) $listed as $file ) {
			$file = $this->google_file_picker_file( $file, $pick );
			if ( null !== $file ) {
				$files[] = $file;
			}
		}

		if ( empty( $session['multiple'] ) ) {
			$files = array_slice( $files, 0, 1 );
		}

		if ( empty( $files ) ) {
			delete_transient( $key );
			return $this->google_file_picker_refusal( $this->google_file_picker_plain( esc_html_x( 'Google did not confirm the file you picked. Please try again.', 'Google file picker', 'uncanny-automator' ) ) );
		}

		$binding = is_array( $session['binding'] ?? null ) ? $session['binding'] : array();

		if ( ! $this->google_file_picker_binding_holds( $binding ) ) {
			return $this->google_file_picker_discard( $key );
		}

		try {
			$reload = (bool) $this->save_google_file_picker_files( $pick, $files, $binding );
		} catch ( Exception $e ) {
			return $this->google_file_picker_refusal( $this->google_file_picker_exception_message( $e ) );
		}

		delete_transient( $key );

		return array(
			'status' => 'picked',
			'files'  => $files,
			'reload' => $reload,
		);
	}

	/**
	 * One file of a pick, as the site keeps it, or null when it is not a file of
	 * the kind asked for.
	 *
	 * The name is kept as plain text, so no place that prints it can run markup
	 * from a file name.
	 *
	 * @param mixed  $file The platform's entry.
	 * @param string $pick The kind that was asked for.
	 *
	 * @return array|null
	 */
	private function google_file_picker_file( $file, $pick ) {

		if ( ! is_array( $file ) ) {
			return null;
		}

		$id        = (string) ( $file['id'] ?? '' );
		$name      = sanitize_text_field( (string) ( $file['name'] ?? '' ) );
		$mime_type = (string) ( $file['mime_type'] ?? '' );
		$expected  = $this->google_file_picker_mime_types()[ $pick ] ?? null;

		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $id ) || '' === $name || null === $expected ) {
			return null;
		}

		if ( '' !== $expected && $expected !== $mime_type ) {
			return null;
		}

		return array(
			'id'        => $id,
			'name'      => $name,
			'mime_type' => sanitize_mime_type( $mime_type ),
			'url'       => esc_url_raw( (string) ( $file['url'] ?? '' ), array( 'https' ) ),
		);
	}

	/**
	 * The Google type of each kind; '' for `file`, which takes any.
	 *
	 * @return array<string, string>
	 */
	private function google_file_picker_mime_types() {
		return array(
			'spreadsheet'  => 'application/vnd.google-apps.spreadsheet',
			'document'     => 'application/vnd.google-apps.document',
			'presentation' => 'application/vnd.google-apps.presentation',
			'form'         => 'application/vnd.google-apps.form',
			'folder'       => 'application/vnd.google-apps.folder',
			'file'         => '',
		);
	}

	/**
	 * Send one picker call through the integration's platform caller and return
	 * its `data`.
	 *
	 * The integration's own error check is left out: what the admin is told
	 * comes from the platform's answer ({@see Platform_Error_Exception}), read
	 * here, so a license refusal is never told as "reconnect".
	 *
	 * @param array $body    The call's body, with its `action`.
	 * @param array $binding The connection the picker started with; the call goes with it, never the default.
	 *
	 * @return array
	 * @throws Platform_Error_Exception When the platform answered with an error.
	 * @throws Exception When the request could not be sent or answered.
	 */
	private function google_file_picker_send( array $body, array $binding = array() ) {

		$args = array( 'exclude_error_check' => true );

		if ( '' !== (string) ( $binding['connection_id'] ?? '' ) ) {
			$args['connection_id'] = (string) $binding['connection_id'];
		}

		$response = $this->api->api_request( $body, null, $args );

		return is_array( $response['data'] ?? null ) ? $response['data'] : array();
	}

	/**
	 * The platform's own sentence for a refusal: reconnect the account, the
	 * permission missing, the license, or run it again.
	 *
	 * @param Response $response The platform's answer.
	 *
	 * @return string
	 */
	private function google_file_picker_platform_message( Response $response ) {

		$message = trim( $response->error_message() );

		if ( '' !== $message ) {
			return $message;
		}

		return $this->google_file_picker_plain( esc_html_x( "Couldn't open the file picker. Please try again.", 'Google file picker', 'uncanny-automator' ) );
	}

	/**
	 * An exception's message as plain text: the caller and the integration
	 * escape what they throw, and the browser prints this as text.
	 *
	 * @param Exception $e The failure.
	 *
	 * @return string
	 */
	private function google_file_picker_exception_message( Exception $e ) {

		$message = trim( $this->google_file_picker_plain( $e->getMessage() ) );

		return '' !== $message ? $message : $this->google_file_picker_unexpected_answer_message();
	}

	/**
	 * @return string
	 */
	private function google_file_picker_expired_message() {
		return $this->google_file_picker_plain( esc_html_x( 'The time to pick a file ran out. Click the button to start again.', 'Google file picker', 'uncanny-automator' ) );
	}

	/**
	 * @return string
	 */
	private function google_file_picker_unexpected_answer_message() {
		return $this->google_file_picker_plain( esc_html_x( "Couldn't open the file picker. Please try again.", 'Google file picker', 'uncanny-automator' ) );
	}

	/**
	 * Escaped text as plain text: the answers are JSON, and the browser prints
	 * their sentences as text, so an escaped quote would show as an entity.
	 *
	 * @param string $escaped Text escaped for HTML.
	 *
	 * @return string
	 */
	private function google_file_picker_plain( $escaped ) {
		return html_entity_decode( (string) $escaped, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * A refusal answer, with the sentence the admin sees.
	 *
	 * @param string $message Plain text.
	 *
	 * @return array
	 */
	private function google_file_picker_refusal( $message ) {
		return array(
			'status'  => 'refused',
			'message' => (string) $message,
		);
	}

	/**
	 * The connection the picker starts with, as {@see google_file_picker_binding()} names it, kept as two strings.
	 *
	 * @return array{connection_id?: string, identity_id?: string}
	 */
	private function google_file_picker_binding_now() {

		$binding = (array) $this->google_file_picker_binding();

		if ( '' === (string) ( $binding['connection_id'] ?? '' ) ) {
			return array();
		}

		return array(
			'connection_id' => (string) $binding['connection_id'],
			'identity_id'   => (string) ( $binding['identity_id'] ?? '' ),
		);
	}

	/**
	 * Forget a session whose connection the site no longer holds as the same account: its pick is that account's,
	 * and is never filed under another.
	 *
	 * @param string $key The session's transient key.
	 *
	 * @return array The answer for the browser.
	 */
	private function google_file_picker_discard( $key ) {

		delete_transient( $key );

		return $this->google_file_picker_refusal( $this->google_file_picker_plain( esc_html_x( 'The connected Google account changed while you were picking. Pick the file again.', 'Google file picker', 'uncanny-automator' ) ) );
	}

	/**
	 * Whether a picker URL is on the platform this site calls: the same scheme,
	 * host and port as `AUTOMATOR_API_URL`.
	 *
	 * @param string $url The picker URL the platform sent.
	 *
	 * @return bool
	 */
	private function is_google_file_picker_platform_url( $url ) {

		$picker   = wp_parse_url( $url );
		$platform = wp_parse_url( defined( 'AUTOMATOR_API_URL' ) ? (string) AUTOMATOR_API_URL : '' );

		if ( ! is_array( $picker ) || ! is_array( $platform ) || empty( $picker['host'] ) || empty( $platform['host'] ) ) {
			return false;
		}

		foreach ( array( 'scheme', 'host', 'port' ) as $part ) {
			if ( strtolower( (string) ( $picker[ $part ] ?? '' ) ) !== strtolower( (string) ( $platform[ $part ] ?? '' ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * A new session id: random, of URL-safe characters, made on the site.
	 *
	 * @return string
	 */
	private function google_file_picker_new_session_id() {
		return wp_generate_password( 32, false, false );
	}

	/**
	 * Whether a posted session id has the shape the site makes.
	 *
	 * @param string $session_id The posted id.
	 *
	 * @return bool
	 */
	private function is_google_file_picker_session_id( $session_id ) {
		return 1 === preg_match( '/^[A-Za-z0-9]{32}$/', (string) $session_id );
	}

	/**
	 * The transient that holds one picker session of this admin's for this integration.
	 *
	 * @param string $session_id The session's id; one the site made.
	 *
	 * @return string
	 */
	private function google_file_picker_session_key( $session_id ) {
		return sprintf( 'automator_google_file_picker_%s_%d_%s', sanitize_key( $this->get_id() ), get_current_user_id(), $session_id );
	}

	/**
	 * How long the site keeps a ticket: the platform's 5 minutes to open the
	 * window, its 15 to pick, and its 5 to read the result.
	 *
	 * @return int Seconds.
	 */
	private function google_file_picker_session_lifetime() {
		return 25 * MINUTE_IN_SECONDS;
	}
}
