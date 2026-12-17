<?php
namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Atomic_Option_Lock;

/**
 * The one lock the take-over and the site's own `/v2` refresh share. Both spend
 * the stored refresh token (Constant Contact rotates it on every refresh), so
 * neither runs while the other is in flight: a refresh during the take-over would
 * hand the platform a refresh token that is already spent, and a take-over during
 * a refresh would spend the token the refresh is using.
 *
 * @since 8.3.0
 */
class Constant_Contact_Token_Lock {

	/** The lock's option. */
	const NAME = 'automator_constant_contact_token_lock';

	/** Longer than a take-over (10 seconds at the platform) or a refresh can take. */
	const TTL = 60;

	/**
	 * The lock.
	 *
	 * @var Atomic_Option_Lock
	 */
	private $lock;

	/**
	 * The longest wait for the lock, whatever a caller asks for; null for no cap.
	 *
	 * @var int|null
	 */
	private $max_wait;

	/**
	 * @param Atomic_Option_Lock|null $lock     The lock; the options table's by default.
	 * @param int|null                $max_wait The longest wait, in seconds, whatever a caller asks for.
	 */
	public function __construct( ?Atomic_Option_Lock $lock = null, ?int $max_wait = null ) {
		$this->lock     = $lock ?? new Atomic_Option_Lock();
		$this->max_wait = $max_wait;
	}

	/**
	 * Run `$work` while holding the lock, waiting up to `$wait_seconds` for it.
	 *
	 * @param callable $work         The take-over or the refresh.
	 * @param int      $wait_seconds How long to wait for the other to finish.
	 *
	 * @return bool Whether `$work` ran: false when the other still held the lock.
	 */
	public function hold( callable $work, int $wait_seconds ): bool {
		$wait  = null === $this->max_wait ? $wait_seconds : min( $wait_seconds, $this->max_wait );
		$owner = $this->lock->acquire( self::NAME, self::TTL, $wait );
		if ( false === $owner ) {
			return false;
		}

		try {
			$work();
		} finally {
			$this->lock->release( self::NAME, $owner );
		}

		return true;
	}
}
