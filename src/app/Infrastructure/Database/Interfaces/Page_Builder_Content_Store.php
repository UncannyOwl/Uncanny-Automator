<?php
declare( strict_types=1 );

namespace Uncanny_Automator\App\Infrastructure\Database\Interfaces;

/**
 * Contract for reading whether the site holds Page Builder content.
 *
 * Page Builder content is a page Page Builder owns, or a global part, in any
 * status a request can reach: everything but trash, auto-draft and inherit.
 *
 * @since 8.3.0
 */
interface Page_Builder_Content_Store {

	/**
	 * Whether the site holds any Page Builder content.
	 *
	 * Reads posts and post meta directly: it runs before custom post types
	 * register on init.
	 *
	 * @return bool
	 * @throws \RuntimeException When WordPress cannot read the answer.
	 */
	public function has_content(): bool;

	/**
	 * Whether a post is a global part or a page Page Builder owns, in any status.
	 *
	 * @param \WP_Post $post Post.
	 *
	 * @return bool
	 */
	public function is_page_builder_post( \WP_Post $post ): bool;

	/**
	 * Whether a post status keeps a post reachable as Page Builder content.
	 *
	 * "new" is the status WordPress gives a post that does not exist yet.
	 *
	 * @param string $post_status Post status.
	 *
	 * @return bool
	 */
	public function is_content_status( string $post_status ): bool;
}
