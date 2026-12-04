<?php
/**
 * Runs work after WordPress has sent the page.
 *
 * @package Uncanny_Automator
 * @since 8.1.2
 */

declare(strict_types=1);

namespace Uncanny_Automator\App\Feature_State\Infrastructure;

use Uncanny_Automator\App\Feature_State\Ports\After_Response_Port;

/**
 * Sends the page with the host's own function, then runs the work.
 *
 * PHP-FPM and LiteSpeed each provide a function that sends the whole response
 * and lets the request keep running. Other hosts keep the connection open
 * until PHP ends, so work done there would still make the visitor wait.
 */
final class WP_After_Response implements After_Response_Port {

	private const HOST_FUNCTIONS = array( 'fastcgi_finish_request', 'litespeed_finish_request' );

	/**
	 * The first host function that exists, or null when the host has none.
	 *
	 * @var callable|null
	 */
	private $send_page = null;

	/**
	 * @param array<int,mixed>|null $send_page_functions Candidates in order of preference.
	 */
	public function __construct( ?array $send_page_functions = null ) {
		foreach ( $send_page_functions ?? self::HOST_FUNCTIONS as $candidate ) {
			if ( is_callable( $candidate ) ) {
				$this->send_page = $candidate;
				return;
			}
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function can_run(): bool {
		return null !== $this->send_page;
	}

	/**
	 * {@inheritDoc}
	 */
	public function run( callable $work ): void {
		if ( null === $this->send_page ) {
			throw new \LogicException( 'This host cannot send the page before running more work.' );
		}

		$send_page = $this->send_page;

		// The last shutdown priority runs after every plugin has written its
		// output and before WordPress closes the object cache the work may use.
		add_action(
			'shutdown',
			static function () use ( $send_page, $work ): void {
				try {
					$send_page();
					$work();
				} catch ( \Throwable $error ) {
					// The page is already complete. A failure here must not turn into
					// a fatal error at the end of an otherwise successful request.
					unset( $error );
				}
			},
			PHP_INT_MAX
		);
	}
}
