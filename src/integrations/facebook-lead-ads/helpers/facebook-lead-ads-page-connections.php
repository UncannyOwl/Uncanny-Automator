<?php
/**
 * Facebook Lead Ads Page Connections
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Facebook_Lead_Ads;

use Uncanny_Automator\App\Infrastructure\Connections\Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Connection_Registry;
use Uncanny_Automator\App\Infrastructure\Connections\Platform_Connection;
use Uncanny_Automator\App\Infrastructure\Connections\Registry_Read_Failed_Exception;

/**
 * The site's platform connections for its Facebook pages.
 *
 * Each page is its own platform account (an Identity per page), so each
 * adopted page has its own v3 `uap_connections` row. None is the
 * integration's default: Lead Ads actions still go to /v2 with the local page
 * token. A row names its page in its metadata (`page_id`, `page_name`). A row
 * without them was created by a connection sync for a connection this site
 * had lost its row for; the next adoption of that page finds it by its
 * connection and names it.
 *
 * Whether a row is subscribed for signed lead events is kept on the row
 * (`webhook_subscription`), with the connection it was recorded for. The
 * platform keys the subscription on the connection, so a row given another
 * connection (a copy attaching to the live site's accounts, a sync) is not
 * subscribed until it registers again.
 *
 * @since 8.0.0
 *
 * @package Uncanny_Automator\Integrations\Facebook_Lead_Ads
 */
final class Facebook_Lead_Ads_Page_Connections {

	/**
	 * The platform's slug for Facebook Lead Ads.
	 *
	 * @var string
	 */
	const INTEGRATION = 'facebook_lead_ads';

	/**
	 * Where a connection stands for a page: the site's row is active.
	 *
	 * @var string
	 */
	const ACTIVE = 'active';

	/**
	 * Where a connection stands for a page: the site's row is down.
	 *
	 * @var string
	 */
	const DOWN = 'down';

	/**
	 * Where a connection stands for a page: the site's row is switched off.
	 *
	 * @var string
	 */
	const QUARANTINED = 'quarantined';

	/**
	 * Where a connection stands for a page: the site holds no row for it.
	 *
	 * @var string
	 */
	const ABSENT = 'absent';

	/**
	 * Where a connection stands for a page: the database did not answer, so
	 * nothing is known. Never an answer to drop on.
	 *
	 * @var string
	 */
	const UNREADABLE = 'unreadable';

	/**
	 * The metadata key a row's subscription is kept under.
	 *
	 * @var string
	 */
	const SUBSCRIPTION = 'webhook_subscription';

	/**
	 * Local uap_connections store.
	 *
	 * @var Connection_Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param Connection_Registry $registry Local uap_connections store.
	 */
	public function __construct( Connection_Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * The active v3 rows that name their page, oldest first.
	 *
	 * @return Connection[]
	 */
	public function page_rows() {

		return array_values(
			array_filter(
				$this->registry->list_for_integration( self::INTEGRATION ),
				function ( Connection $row ) {
					return ! $row->is_legacy() && '' !== $this->page_id_of( $row );
				}
			)
		);
	}

	/**
	 * Every v3 Lead Ads row, whatever its status and whether or not it names
	 * its page.
	 *
	 * @return Connection[]
	 */
	public function all_rows() {

		return array_values(
			array_filter(
				$this->registry->list_for_integration( self::INTEGRATION, false ),
				static function ( Connection $row ) {
					return ! $row->is_legacy();
				}
			)
		);
	}

	/**
	 * The page's active connection.
	 *
	 * @param string $page_id The Facebook page id.
	 *
	 * @return Connection|null
	 */
	public function row_for_page( $page_id ) {

		foreach ( $this->page_rows() as $row ) {
			if ( (string) $page_id === $this->page_id_of( $row ) ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * @param Connection $row A Lead Ads row.
	 *
	 * @return string The page the row names, '' when it names none.
	 */
	public function page_id_of( Connection $row ) {

		$page_id = $row->metadata()['page_id'] ?? '';

		return is_scalar( $page_id ) ? (string) $page_id : '';
	}

	/**
	 * Whether the row's current connection is subscribed for signed lead events.
	 *
	 * @param Connection $row A Lead Ads row.
	 *
	 * @return bool
	 */
	public function is_subscribed( Connection $row ) {

		$subscription = $row->metadata()[ self::SUBSCRIPTION ] ?? null;

		return is_array( $subscription ) && $row->connection_id() === ( $subscription['connection_id'] ?? '' );
	}

	/**
	 * Record that the row's connection is subscribed, on the row as it is now.
	 *
	 * @param Connection $row The row the platform subscribed.
	 *
	 * @return bool False when the row is gone or holds another connection now,
	 *              or the write failed.
	 */
	public function record_subscription( Connection $row ) {

		$current = $this->registry->get_by_id( $row->id() );

		if ( null === $current || $current->connection_id() !== $row->connection_id() ) {
			return false;
		}

		$metadata                       = $current->metadata();
		$metadata[ self::SUBSCRIPTION ] = array(
			'connection_id' => $current->connection_id(),
		);

		return $this->registry->replace_metadata( $current->id(), $metadata );
	}

	/**
	 * Where the connection stands for the page, from one read of its row.
	 *
	 * - ACTIVE: an active row with that connection that names the page, or
	 *   names no page yet (a row a connection sync created, which the page's
	 *   next adoption names).
	 * - DOWN: such a row that is needing the user to sign in again, expired or
	 *   revoked. The platform may still deliver to it (its own account mark, a
	 *   Meta-rejected token, is not a revocation), so the row alone cannot say
	 *   a delivery is not this site's.
	 * - QUARANTINED: such a row the admin switched off. A delivery does not
	 *   switch it back on.
	 * - ABSENT: the read succeeded and no row of this site's holds that
	 *   connection for the page.
	 * - UNREADABLE: the read failed, so the row may be any of the above.
	 *
	 * @param string $page_id       The Facebook page id.
	 * @param string $connection_id The platform connection.
	 *
	 * @return string One of ACTIVE, DOWN, QUARANTINED, ABSENT or UNREADABLE.
	 */
	public function standing_for_page( $page_id, $connection_id ) {

		if ( '' === (string) $connection_id ) {
			return self::ABSENT;
		}

		try {
			$row = $this->registry->read_by_connection_id( (string) $connection_id );
		} catch ( Registry_Read_Failed_Exception $unread ) {
			automator_log( 'The row for a Facebook Lead Ads connection could not be read: ' . $unread->getMessage(), 'Facebook_Lead_Ads_Page_Connections', true );
			return self::UNREADABLE;
		}

		if ( null === $row || $row->is_legacy() || self::INTEGRATION !== $row->integration() ) {
			return self::ABSENT;
		}

		$named = $this->page_id_of( $row );

		if ( '' !== $named && (string) $page_id !== $named ) {
			return self::ABSENT;
		}

		if ( $row->is_active() ) {
			return self::ACTIVE;
		}

		return in_array( $row->status(), array( Connection::STATUS_REQUIRES_REAUTH, Connection::STATUS_EXPIRED, Connection::STATUS_REVOKED ), true )
			? self::DOWN
			: self::QUARANTINED;
	}

	/**
	 * Keep the connection the platform adopted for a page.
	 *
	 * A row that already holds the connection, or the same account (the page's
	 * identity), is rewritten in place rather than duplicated: a row a sync
	 * created for a connection this site had lost its row for, or a row this
	 * site inherited as a copy and switched off. A row that keeps its
	 * connection keeps its metadata; a row given a new connection starts
	 * again from the page's facts, so nothing it said about the old
	 * connection (a quarantine, a subscription) carries over.
	 *
	 * @param string              $page_id    The Facebook page id.
	 * @param string              $page_name  The page's name.
	 * @param Platform_Connection $connection The adopted connection.
	 *
	 * @return Connection|null The page's row, null when it could not be written.
	 */
	public function store_adopted( $page_id, $page_name, Platform_Connection $connection ) {

		$facts = array(
			'page_id'   => (string) $page_id,
			'page_name' => (string) $page_name,
		);
		if ( '' !== $connection->external_user_label() ) {
			$facts['external_user_label'] = $connection->external_user_label();
		}

		$existing = $this->existing_row_for( $connection );

		if ( null === $existing ) {
			return $this->store_new( $page_name, $connection, $facts );
		}

		$metadata = $existing->connection_id() === $connection->connection_id()
			? array_merge( $existing->metadata(), $facts )
			: $facts;

		$identity_id = '' !== $connection->identity_id() ? $connection->identity_id() : (string) $existing->identity_id();

		if ( ! $this->registry->bind( $existing->id(), $connection->connection_id(), $connection->connection_signature(), $identity_id, Connection::STATUS_ACTIVE, $metadata ) ) {
			return null;
		}

		return $this->registry->get_by_id( $existing->id() );
	}

	/**
	 * Remove the row.
	 *
	 * @param Connection $row A Lead Ads row.
	 *
	 * @return void
	 */
	public function remove( Connection $row ) {
		$this->registry->delete( $row->id() );
	}

	/**
	 * The v3 row that already holds the connection, or its account.
	 *
	 * @param Platform_Connection $connection The adopted connection.
	 *
	 * @return Connection|null
	 */
	private function existing_row_for( Platform_Connection $connection ) {

		$row = $this->registry->get_by_connection_id( $connection->connection_id() );

		if ( null === $row && '' !== $connection->identity_id() ) {
			$row = $this->registry->get_by_identity( self::INTEGRATION, $connection->identity_id() );
		}

		return null !== $row && ! $row->is_legacy() && self::INTEGRATION === $row->integration() ? $row : null;
	}

	/**
	 * Store a new row for the page. It is never the integration's default.
	 *
	 * @param string               $page_name  The page's name.
	 * @param Platform_Connection  $connection The adopted connection.
	 * @param array<string, mixed> $metadata   The page's facts.
	 *
	 * @return Connection|null The row; when another run stored it first, that row.
	 */
	private function store_new( $page_name, Platform_Connection $connection, array $metadata ) {

		$id = $this->registry->store(
			array(
				'connection_id'        => $connection->connection_id(),
				'connection_signature' => $connection->connection_signature(),
				'identity_id'          => $connection->identity_id(),
				'integration'          => self::INTEGRATION,
				'platform_version'     => Connection::PLATFORM_VERSION_V3,
				'label'                => '' !== (string) $page_name ? (string) $page_name : null,
				'metadata'             => $metadata,
				'status'               => Connection::STATUS_ACTIVE,
				'is_default'           => false,
			)
		);

		return 0 !== $id
			? $this->registry->get_by_id( $id )
			: $this->registry->get_by_connection_id( $connection->connection_id() );
	}
}
