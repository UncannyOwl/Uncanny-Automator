<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Presentation\Admin;

use Uncanny_Automator\App\Presentation\Admin\Notices\Notice;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Action;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Dismissal;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Message;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Screen;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Server\Pending_Approval_Cookie;

/**
 * "Finish connecting your AI app", on Automator's screens, for an
 * administrator who signed in on the way to the approval page and was sent
 * somewhere else, while the approval is still pending. "Review connection"
 * picks up where they left off.
 *
 * @since 8.1.2
 */
final class Mcp_Pending_Approval_Notice extends Notice {

	/**
	 * @var Pending_Approval_Cookie
	 */
	private $cookie;

	/**
	 * @param Pending_Approval_Cookie|null $cookie The remembered approval page.
	 */
	public function __construct( ?Pending_Approval_Cookie $cookie = null ) {
		$this->cookie = $cookie ?? new Pending_Approval_Cookie();
	}

	/**
	 * @return string
	 */
	public function id(): string {
		return 'mcp-pending-approval';
	}

	/**
	 * Only an administrator can approve.
	 *
	 * @return string
	 */
	public function capability(): string {
		return 'manage_options';
	}

	/**
	 * @return string
	 */
	public function placement(): string {
		return self::AUTOMATOR_SCREENS;
	}

	/**
	 * @return Notice_Dismissal
	 */
	public function dismissal(): Notice_Dismissal {
		return Notice_Dismissal::per_user( Pending_Approval_Cookie::SECONDS );
	}

	/**
	 * @param Notice_Screen $screen The screen.
	 *
	 * @return Notice_Message|null
	 */
	public function message( Notice_Screen $screen ): ?Notice_Message {
		$url = $this->cookie->pending();

		return null === $url ? null : $this->offer( $url );
	}

	/**
	 * @return Notice_Message[]
	 */
	public function previews(): array {
		return array( $this->offer( home_url( '/wp-json/automator/v1/oauth/authorize' ) ) );
	}

	/**
	 * @param string $url The approval page.
	 */
	private function offer( string $url ): Notice_Message {
		return Notice_Message::info( esc_html_x( 'Finish connecting your AI app', 'Admin notice', 'uncanny-automator' ) )
			->with_paragraph( esc_html__( 'You’re signed in to WordPress. Continue to the approval page to review and approve the connection.', 'uncanny-automator' ) )
			->with_action( Notice_Action::link( esc_html__( 'Review connection', 'uncanny-automator' ), $url )->primary() )
			->with_action( Notice_Action::dismiss( esc_html__( 'Dismiss', 'uncanny-automator' ) ) );
	}
}
