<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Transports\Restful\Utilities;

use LogicException;
use WP_REST_Request;
use WP_REST_Response;

/**
 * A success response whose list is written out a chunk at a time, so the whole list is never held at once.
 *
 * The body is the `Rest_Success` envelope around `data`: the list under its key, then the rest of `data`.
 * Once hooked in (add_serve_filter()), serve() writes it on `rest_pre_serve_request` in place of WordPress,
 * byte for byte what WordPress would write for the built response. Anything that shapes the body otherwise
 * gets the built response instead: reading or replacing the data, a request other than a plain GET (`HEAD`,
 * `_jsonp`, `_pretty`), a status other than 200, a link to add or embed, or a filter on the echoed data or
 * its encoding.
 *
 * @since 8.2.0
 */
final class Streamed_Rest_Response extends WP_REST_Response {

	/**
	 * Stands in for the list's one item while the envelope around the list is encoded.
	 *
	 * @since 8.2.0
	 *
	 * @var string
	 */
	const LIST_MARKER = '__automator_streamed_list__';

	/**
	 * Key of the streamed list inside the envelope's `data`.
	 *
	 * @since 8.2.0
	 *
	 * @var string
	 */
	private $list_key = '';

	/**
	 * One reader per chunk, each returning that chunk's items; null once sent, read or replaced.
	 *
	 * @since 8.2.0
	 *
	 * @var array<int,callable>|null
	 */
	private $chunks = null;

	/**
	 * Returns the rest of `data`; null once sent, read or replaced.
	 *
	 * @since 8.2.0
	 *
	 * @var callable|null
	 */
	private $rest = null;

	/**
	 * Returns the same response fully built; null once sent, read or replaced.
	 *
	 * @since 8.2.0
	 *
	 * @var callable|null
	 */
	private $built = null;

	/**
	 * Whether any of the list's items has been sent, so the next ones follow a comma.
	 *
	 * @since 8.2.0
	 *
	 * @var bool
	 */
	private $items_sent = false;

	/**
	 * A response that writes its list out a chunk at a time.
	 *
	 * @since 8.2.0
	 *
	 * @param string              $list_key Key of the streamed list inside the envelope's `data`.
	 * @param array<int,callable> $chunks   One reader per chunk, function (): array, called once each, in order: each
	 *                                      returns that chunk's items, a list wp_json_encode() can encode.
	 * @param callable            $rest     function (): array<string,mixed>, the rest of `data`, called once after the
	 *                                      last chunk.
	 * @param callable            $built    Returns the same response fully built, as a WP_REST_Response.
	 */
	public function __construct( string $list_key, array $chunks, callable $rest, callable $built ) {
		parent::__construct();

		$this->list_key = $list_key;
		$this->chunks   = $chunks;
		$this->rest     = $rest;
		$this->built    = $built;
	}

	/**
	 * Hook this response in to serve itself: serve() on `rest_pre_serve_request` at priority 10, until the
	 * response is served, read or replaced.
	 *
	 * @since 8.2.0
	 *
	 * @return void
	 */
	public function add_serve_filter(): void {
		add_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10, 4 );
	}

	/**
	 * The response's data: on the first call, the built response's data and status, which ends streaming.
	 * Null once the body was sent: nothing is built then.
	 *
	 * @since 8.2.0
	 *
	 * @return mixed
	 */
	public function get_data() {
		if ( null !== $this->built ) {
			$built = $this->built;
			$this->end_streaming();
			$response = $built();
			$this->set_status( $response->get_status() );
			parent::set_data( $response->get_data() );
		}

		return parent::get_data();
	}

	/**
	 * Replace the response's data, which ends streaming.
	 *
	 * @since 8.2.0
	 *
	 * @param mixed $data Response data.
	 * @return void
	 */
	public function set_data( $data ) {
		$this->end_streaming();
		parent::set_data( $data );
	}

	/**
	 * Whether the body can be written as it is built, the same bytes WordPress would write for the built response.
	 *
	 * @since 8.2.0
	 *
	 * @param WP_REST_Request $request The request being served.
	 * @return bool
	 */
	public function can_stream( WP_REST_Request $request ): bool {
		return null !== $this->chunks
			&& 'GET' === $request->get_method()
			&& ! $request->has_param( '_jsonp' )
			&& ! $request->has_param( '_pretty' )
			&& 200 === $this->get_status()
			&& array() === $this->get_links()
			&& ! has_filter( 'rest_pre_echo_response' )
			&& ! has_filter( 'rest_json_encode_options' );
	}

	/**
	 * Echo the whole body once: the envelope up to the list, each chunk's items, then the rest of the envelope.
	 * The built response is dropped first, so get_data() returns null afterwards.
	 *
	 * @since 8.2.0
	 *
	 * @return void
	 * @throws LogicException When the body was already sent or the data read or replaced.
	 */
	public function send(): void {
		if ( null === $this->chunks || null === $this->rest ) {
			throw new LogicException( 'A streamed REST response is sent once, before its data is read or replaced.' );
		}
		$chunks = $this->chunks;
		$rest   = $this->rest;
		$this->end_streaming();

		$this->output( $this->before_the_list() );
		foreach ( $chunks as $read_chunk ) {
			$this->output_items( $read_chunk() );
		}
		$this->output( $this->after_the_list( $rest() ) );
	}

	/**
	 * Write this response in place of WordPress (`rest_pre_serve_request`), when it is the one being served and
	 * can be streamed. The filter comes off on every call: WordPress serves one response per request.
	 *
	 * @since 8.2.0
	 *
	 * @param mixed $served  Whether the request was already served.
	 * @param mixed $result  The response to send.
	 * @param mixed $request The request being served.
	 * @param mixed $server  The REST server.
	 * @return mixed $served untouched, or true once this response is sent.
	 */
	public function serve( $served, $result, $request, $server ) {
		$this->remove_serve_filter();
		if ( $served || $this !== $result || ! $request instanceof WP_REST_Request || ! $this->can_stream( $request ) ) {
			return $served;
		}

		$this->send();

		return true;
	}

	/**
	 * Drop the chunks, the rest and the built response, and leave `rest_pre_serve_request`.
	 *
	 * @since 8.2.0
	 *
	 * @return void
	 */
	private function end_streaming(): void {
		$this->chunks = null;
		$this->rest   = null;
		$this->built  = null;
		$this->remove_serve_filter();
	}

	/**
	 * Take serve() off `rest_pre_serve_request`, so the hook holds no response once it is done with.
	 *
	 * @since 8.2.0
	 *
	 * @return void
	 */
	private function remove_serve_filter(): void {
		remove_filter( 'rest_pre_serve_request', array( $this, 'serve' ), 10 );
	}

	/**
	 * Write one chunk's items into the list, after a comma when items came before them. An empty chunk writes nothing.
	 *
	 * @since 8.2.0
	 *
	 * @param array<int,mixed> $items The chunk's items.
	 * @return void
	 */
	private function output_items( array $items ): void {
		if ( array() === $items ) {
			return;
		}

		$json = substr( (string) wp_json_encode( array_values( $items ) ), 1, -1 );
		$this->output( $this->items_sent ? ',' . $json : $json );
		$this->items_sent = true;
	}

	/**
	 * Write part of the body.
	 *
	 * @since 8.2.0
	 *
	 * @param string $json Part of the body, from wp_json_encode().
	 * @return void
	 */
	private function output( string $json ): void {
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode().
	}

	/**
	 * The encoded envelope up to the list's first item, ending with the list's `[`.
	 *
	 * @since 8.2.0
	 *
	 * @return string
	 */
	private function before_the_list(): string {
		return $this->envelope_around_list( array() )['before'];
	}

	/**
	 * The encoded envelope from the list's `]` on, with the rest of `data` after the list.
	 *
	 * @since 8.2.0
	 *
	 * @param array<string,mixed> $rest The rest of `data`.
	 * @return string
	 */
	private function after_the_list( array $rest ): string {
		return $this->envelope_around_list( $rest )['after'];
	}

	/**
	 * The encoded envelope cut around its list, which holds only the marker: before it (ending with `[`) and after
	 * it (starting with `]`).
	 *
	 * @since 8.2.0
	 *
	 * @param array<string,mixed> $rest The rest of `data`.
	 * @return array{before: string, after: string}
	 * @throws LogicException When the envelope can't be encoded.
	 */
	private function envelope_around_list( array $rest ): array {
		$envelope = (string) wp_json_encode( ( new Rest_Success( array( $this->list_key => array( self::LIST_MARKER ) ) + $rest ) )->to_array() );
		$marker   = (string) wp_json_encode( self::LIST_MARKER );
		$at       = strpos( $envelope, $marker );
		if ( false === $at ) {
			throw new LogicException( 'The envelope around a streamed list could not be encoded.' );
		}

		return array(
			'before' => substr( $envelope, 0, $at ),
			'after'  => substr( $envelope, $at + strlen( $marker ) ),
		);
	}
}
