<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Stores;

use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Page_Builder_Content_Store;

/**
 * Reads Page Builder pages and global parts from posts and post meta.
 *
 * @since 8.3.0
 */
final class WP_Page_Builder_Content_Store implements Page_Builder_Content_Store {

	/**
	 * Post meta that marks a page Page Builder owns.
	 */
	public const OWNERSHIP_META_KEY = '_uncanny_page_builder_owned';

	/**
	 * Page Builder's global part post type.
	 */
	public const GLOBAL_PART_POST_TYPE = 'upb_global_part';

	/**
	 * Statuses no request reaches content in.
	 */
	private const UNREACHABLE_STATUSES = array( 'trash', 'auto-draft', 'inherit' );

	/**
	 * The status WordPress passes as the old one when a post is created.
	 */
	private const NOT_CREATED_STATUS = 'new';

	/**
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * @param \wpdb $wpdb WordPress database.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * {@inheritdoc}
	 */
	public function has_content(): bool {
		return $this->has_global_part() || $this->has_owned_page();
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_page_builder_post( \WP_Post $post ): bool {
		return self::GLOBAL_PART_POST_TYPE === $post->post_type
			|| '1' === (string) get_post_meta( (int) $post->ID, self::OWNERSHIP_META_KEY, true );
	}

	/**
	 * {@inheritdoc}
	 */
	public function is_content_status( string $post_status ): bool {
		return self::NOT_CREATED_STATUS !== $post_status && ! in_array( $post_status, self::UNREACHABLE_STATUSES, true );
	}

	/**
	 * Whether a reachable global part exists.
	 *
	 * @return bool
	 * @throws \RuntimeException When WordPress cannot read the answer.
	 */
	private function has_global_part(): bool {
		$wpdb = $this->wpdb;

		$query = $wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type = %s
			AND post_status NOT IN (%s, %s, %s)
			LIMIT 1",
			self::GLOBAL_PART_POST_TYPE,
			self::UNREACHABLE_STATUSES[0],
			self::UNREACHABLE_STATUSES[1],
			self::UNREACHABLE_STATUSES[2]
		);

		return $this->found( $query );
	}

	/**
	 * Whether a reachable owned page exists.
	 *
	 * @return bool
	 * @throws \RuntimeException When WordPress cannot read the answer.
	 */
	private function has_owned_page(): bool {
		$wpdb = $this->wpdb;

		$query = $wpdb->prepare(
			"SELECT pages.ID
			FROM {$wpdb->posts} AS pages
			INNER JOIN {$wpdb->postmeta} AS ownership ON ownership.post_id = pages.ID
			WHERE ownership.meta_key = %s
			AND ownership.meta_value = %s
			AND pages.post_status NOT IN (%s, %s, %s)
			LIMIT 1",
			self::OWNERSHIP_META_KEY,
			'1',
			self::UNREACHABLE_STATUSES[0],
			self::UNREACHABLE_STATUSES[1],
			self::UNREACHABLE_STATUSES[2]
		);

		return $this->found( $query );
	}

	/**
	 * Run a prepared one-row query.
	 *
	 * @param mixed $query Prepared query.
	 *
	 * @return bool Whether it found a row.
	 * @throws \RuntimeException When the query cannot run.
	 */
	private function found( $query ): bool {
		$wpdb = $this->wpdb;

		if ( ! is_string( $query ) ) {
			throw new \RuntimeException( 'WordPress cannot prepare the Page Builder content query.' );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; the answer is cached in Page_Builder_Content_Presence.
		$row_id = $wpdb->get_var( $query );

		if ( isset( $wpdb->last_error ) && '' !== trim( (string) $wpdb->last_error ) ) {
			throw new \RuntimeException( 'WordPress cannot read Page Builder content.' );
		}

		return null !== $row_id;
	}
}
