<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Presentation\Admin;

use Uncanny_Automator\App\Presentation\Admin\Notices\Notice;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Dismissal;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Message;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Screen;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge\Hosted_Removal_Notices;

/**
 * Tells an administrator that the person who holds the site's license
 * removed their AI connection at mcp.automatorplugin.com, and when, on
 * Automator's screens. Only the removed administrator sees it.
 * It goes away once they connect again, or for good when they dismiss it.
 *
 * @since 8.1.2
 */
final class Ai_Connection_Removed_Notice extends Notice {

	/**
	 * @var Hosted_Removal_Notices
	 */
	private $removals;

	/**
	 * @var callable
	 */
	private $holder;

	/**
	 * @param Hosted_Removal_Notices|null $removals The remembered removals.
	 * @param callable|null               $holder   Returns the license holder's name, or null.
	 */
	public function __construct( ?Hosted_Removal_Notices $removals = null, ?callable $holder = null ) {
		$this->removals = $removals ?? new Hosted_Removal_Notices();
		$this->holder   = $holder ?? static function () {
			return Ai_Connection_Stopped_Notices::license_holder();
		};
	}

	/**
	 * @return string
	 */
	public function id(): string {
		return 'ai-connection-removed';
	}

	/**
	 * @return string
	 */
	public function capability(): string {
		return automator_get_capability();
	}

	/**
	 * @return string
	 */
	public function placement(): string {
		return self::AUTOMATOR_SCREENS;
	}

	/**
	 * Dismissed for this removal only: a later removal shows the notice again.
	 *
	 * @return Notice_Dismissal
	 */
	public function dismissal(): Notice_Dismissal {
		return Notice_Dismissal::per_user( 0, (string) $this->removals->removed_at( get_current_user_id() ) );
	}

	/**
	 * @param Notice_Screen $screen The screen.
	 *
	 * @return Notice_Message|null
	 */
	public function message( Notice_Screen $screen ): ?Notice_Message {
		$removed_at = $this->removals->removed_at( get_current_user_id() );
		if ( null === $removed_at ) {
			return null;
		}

		return $this->removed( ( $this->holder )(), $removed_at );
	}

	/**
	 * @return Notice_Message[]
	 */
	public function previews(): array {
		return array( $this->removed( 'Dana Reyes', time() ) );
	}

	/**
	 * @param string|null $holder     The license holder's name, or null.
	 * @param int         $removed_at When the connection was removed.
	 */
	private function removed( ?string $holder, int $removed_at ): Notice_Message {
		$date = wp_date( (string) get_option( 'date_format' ), $removed_at );
		$text = null === $holder
			? sprintf(
				/* translators: %s: The date the connection was removed. */
				esc_html__( 'The license holder removed your AI’s access to this site on %s. Ask them to select Allow again on their Members page at mcp.automatorplugin.com, then reconnect the site.', 'uncanny-automator' ),
				esc_html( (string) $date )
			)
			: sprintf(
				/* translators: 1: The name of the person who holds the site's license. 2: The date the connection was removed. */
				esc_html__( '%1$s, the license holder, removed your AI’s access to this site on %2$s. Ask %1$s to select Allow again on their Members page at mcp.automatorplugin.com, then reconnect the site.', 'uncanny-automator' ),
				esc_html( $holder ),
				esc_html( (string) $date )
			);

		return Notice_Message::warning( esc_html_x( 'Your AI connection was removed', 'Admin notice', 'uncanny-automator' ) )
			->with_paragraph( $text );
	}
}
