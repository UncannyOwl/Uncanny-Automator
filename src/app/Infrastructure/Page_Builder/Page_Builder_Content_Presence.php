<?php

declare(strict_types=1);

namespace Uncanny_Automator\App\Infrastructure\Page_Builder;

use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Page_Builder_Content_Store;
use Uncanny_Automator\App\Infrastructure\Database\Stores\WP_Page_Builder_Content_Store;

/**
 * Remembers whether the site holds Page Builder content.
 *
 * The answer decides whether a visitor's page view boots Page Builder, so it
 * is read on every request and stored in an autoloaded option instead of
 * queried each time.
 *
 * The stored answer never says "none" while content exists:
 * - any change that can make a post content, or stop it being so, forgets the
 *   answer: forgetting can never store a wrong one;
 * - a request that has to read the answer first stores a claim of its own, a
 *   value no other request uses, and replaces exactly that claim with what it
 *   read. A change made while it read has forgotten or replaced the claim, so
 *   an older read never lands.
 *
 * @since 8.3.0
 */
final class Page_Builder_Content_Presence {

	public const OPTION_NAME = 'automator_page_builder_has_content';

	private const YES = 'yes';
	private const NO  = 'no';

	/**
	 * Prefix of a reading request's claim.
	 */
	private const CLAIM_PREFIX = 'reading:';

	/**
	 * @var Page_Builder_Content_Store
	 */
	private $store;

	/**
	 * @param Page_Builder_Content_Store|null $store Content store.
	 */
	public function __construct( ?Page_Builder_Content_Store $store = null ) {
		$this->store = $store ?? Database::get_page_builder_content_store();
	}

	/**
	 * Whether the site holds Page Builder content.
	 *
	 * @return bool
	 * @throws \RuntimeException When WordPress cannot read the answer; this request's claim is withdrawn then.
	 */
	public function has_content(): bool {
		$stored = automator_get_option( self::OPTION_NAME, '' );

		if ( self::YES === $stored ) {
			return true;
		}

		if ( self::NO === $stored ) {
			return false;
		}

		return $this->read_and_store();
	}

	/**
	 * Take in a change to a page's Page Builder ownership.
	 *
	 * Hooked to added_post_meta, updated_post_meta and deleted_post_meta.
	 *
	 * @param mixed $meta_id   Meta ID, or IDs when deleted.
	 * @param mixed $object_id Post ID.
	 * @param mixed $meta_key  Meta key.
	 *
	 * @return void
	 */
	public function ownership_changed( $meta_id, $object_id, $meta_key ): void {
		unset( $meta_id, $object_id );

		if ( WP_Page_Builder_Content_Store::OWNERSHIP_META_KEY === $meta_key ) {
			$this->forget();
		}
	}

	/**
	 * Take in a status change that can make a post content or stop it being so.
	 *
	 * Hooked to transition_post_status. Creating a post moves it from "new". A
	 * change between two reachable statuses (draft to publish), and any change
	 * to a post that is neither a global part nor an owned page, change nothing.
	 *
	 * @param mixed $new_status New status.
	 * @param mixed $old_status Old status.
	 * @param mixed $post       Post.
	 *
	 * @return void
	 */
	public function status_changed( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		if ( $this->store->is_content_status( (string) $new_status ) === $this->store->is_content_status( (string) $old_status ) ) {
			return;
		}

		if ( $this->store->is_page_builder_post( $post ) ) {
			$this->forget();
		}
	}

	/**
	 * Take in a deleted global part.
	 *
	 * Hooked to deleted_post. A deleted owned page reaches ownership_changed
	 * when WordPress deletes its meta.
	 *
	 * @param mixed $post_id Post ID.
	 * @param mixed $post    Post.
	 *
	 * @return void
	 */
	public function post_deleted( $post_id, $post = null ): void {
		unset( $post_id );

		if ( $post instanceof \WP_Post && WP_Page_Builder_Content_Store::GLOBAL_PART_POST_TYPE === $post->post_type ) {
			$this->forget();
		}
	}

	/**
	 * Forget the stored answer, or a reading request's claim; the next request reads it again.
	 *
	 * @return void
	 */
	public function forget(): void {
		automator_delete_option( self::OPTION_NAME );
	}

	/**
	 * Read the answer and store it, unless a change came in while it was read.
	 *
	 * @return bool
	 * @throws \Throwable When WordPress cannot read the answer; this request's claim is withdrawn first.
	 */
	private function read_and_store(): bool {
		$claim = $this->claim();

		if ( self::YES === $claim ) {
			return true;
		}

		if ( self::NO === $claim ) {
			return false;
		}

		try {
			$has_content = $this->store->has_content();
		} catch ( \Throwable $throwable ) {
			if ( '' !== $claim ) {
				automator_options()->delete_option_if_unchanged( self::OPTION_NAME, $claim );
			}
			throw $throwable;
		}

		if ( '' !== $claim ) {
			automator_options()->update_option_if_unchanged( self::OPTION_NAME, $has_content ? self::YES : self::NO, $claim );
		}

		return $has_content;
	}

	/**
	 * Claim the answer for this request.
	 *
	 * A claim is a plain string, so the stored value is the claim itself.
	 *
	 * @return string This request's claim; another value as stored (another reading
	 *                request's claim, taken over when that request ended before it
	 *                stored an answer, or a value this class never writes, replaced the
	 *                same way); "yes" or "no" when an answer was stored meanwhile; ''
	 *                when the answer was forgotten meanwhile, and this request's read
	 *                is then not stored.
	 */
	private function claim(): string {
		$claim = self::CLAIM_PREFIX . wp_generate_uuid4();

		if ( automator_add_option( self::OPTION_NAME, $claim ) ) {
			return $claim;
		}

		return (string) automator_options()->get_stored_value( self::OPTION_NAME );
	}
}
