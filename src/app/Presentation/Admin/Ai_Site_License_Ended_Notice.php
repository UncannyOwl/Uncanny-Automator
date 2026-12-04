<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Presentation\Admin;

use Throwable;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Dismissal;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Message;
use Uncanny_Automator\App\Presentation\Admin\Notices\Notice_Screen;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\Hosted_Bridge\Hosted_Ai_Dashboard;

/**
 * "This site’s Uncanny Automator license is inactive", on Automator's
 * screens, while the hosted service refuses the site's AI tool
 * uses because the license it runs on is no longer valid. Every connection
 * is kept, so it works again once the license is renewed. Hidden for a day
 * per user.
 *
 * @since 8.1.2
 */
final class Ai_Site_License_Ended_Notice extends Notice {

	/**
	 * @var callable
	 */
	private $meter;

	/**
	 * @var callable
	 */
	private $holder;

	/**
	 * @param callable|null $meter  Returns the hosted AI meter; the Dashboard's when not given.
	 * @param callable|null $holder Returns the license holder's name, or null.
	 */
	public function __construct( ?callable $meter = null, ?callable $holder = null ) {
		$this->meter  = $meter ?? static function () {
			// Only a kept read: WordPress draws this notice on every Automator screen, which must not wait on the hosted service.
			return Hosted_Ai_Dashboard::instance()->kept_ai_tool_uses();
		};
		$this->holder = $holder ?? static function () {
			return Ai_Connection_Stopped_Notices::license_holder();
		};
	}

	/**
	 * @return string
	 */
	public function id(): string {
		return 'ai-site-license-ended';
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
	 * @return Notice_Dismissal
	 */
	public function dismissal(): Notice_Dismissal {
		return Notice_Dismissal::per_user( DAY_IN_SECONDS );
	}

	/**
	 * @param Notice_Screen $screen The screen.
	 *
	 * @return Notice_Message|null
	 */
	public function message( Notice_Screen $screen ): ?Notice_Message {
		try {
			$meter = ( $this->meter )();
		} catch ( Throwable $error ) {
			return null;
		}
		if ( ! is_array( $meter ) || empty( $meter['license_ended'] ) ) {
			return null;
		}

		return $this->ended( ( $this->holder )() );
	}

	/**
	 * @return Notice_Message[]
	 */
	public function previews(): array {
		return array( $this->ended( 'Dana Reyes' ) );
	}

	/**
	 * @param string|null $holder The license holder's name, or null.
	 */
	private function ended( ?string $holder ): Notice_Message {
		$ask = null === $holder
			? esc_html__( 'Ask the license holder to renew the license.', 'uncanny-automator' )
			: sprintf(
				/* translators: %s: The name of the person who holds the site's license. */
				esc_html__( 'Ask %s, the license holder, to renew the license.', 'uncanny-automator' ),
				esc_html( $holder )
			);

		return Notice_Message::error( esc_html_x( 'This site’s Uncanny Automator license is inactive', 'Admin notice', 'uncanny-automator' ) )
			->with_paragraph(
				esc_html__( 'AI apps can’t use this site right now.', 'uncanny-automator' )
				. ' ' . $ask . ' '
				. esc_html__( 'Your connections stay in place. Site access resumes after Uncanny Automator confirms the renewal.', 'uncanny-automator' )
			);
	}
}
