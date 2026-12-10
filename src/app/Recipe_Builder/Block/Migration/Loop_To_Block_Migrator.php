<?php
declare(strict_types=1);

namespace Uncanny_Automator\App\Recipe_Builder\Block\Migration;

use Uncanny_Automator\App\Infrastructure\Database\Stores\WP_Recipe_Legacy_Meta_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Recipe_Legacy_Meta_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Block_Modifier_Store;
use Uncanny_Automator\App\Infrastructure\Database\Interfaces\Block_Store;
use Uncanny_Automator\App\Recipe_Builder\Block\Enums\Block_Type;

/**
 * Loops fold-in migrator (Hybrid E).
 *
 * Renames legacy `uo-loop` posts to `uo-block` (`block_type='loop'`) and
 * legacy `uo-loop-filter` posts to `uo-block-modifier`
 * (`block_modifier_type='loop_filter'`) in place — post ids are preserved
 * so children's `post_parent` FKs keep working without a re-walk.
 *
 * **One loop at a time, its filters first.** A loop joins the recipe tree
 * the moment it is renamed, so its filters are renamed before it: a rename
 * WordPress refuses leaves that loop out of the tree, never in it with a
 * filter missing. The recipe's other loops fold anyway, and the failure is
 * thrown once they have. Filter discovery is scoped to the recipe, so a
 * filter whose loop is already folded (releases before <version> folded
 * loops first, and a filter can be inserted after) is caught the next time
 * `migrate()` runs. Idempotent: post-type-restricted lookups skip
 * already-folded posts.
 *
 * No recipe-level watermark — earlier versions stamped one, but that
 * prevented loops created in the legacy builder AFTER migration from
 * being folded in (caught by the `recipe-tree` CLI on a real recipe
 * with a stray uo-loop).
 *
 * Trigger point: only {@see Loop_Fold_Bulk_Migration}. Its site-wide pass
 * ({@see Migration_Hooks::maybe_run_loop_fold_bulk_migration()}, on `init`) is
 * option-gated, recorded as done only when every recipe folded, and forgotten
 * by a database upgrade (`Automator_DB::activation()`). Until it is recorded, a
 * recipe read folds that recipe first ({@see Loop_Fold_Bulk_Migration::fold_recipe()},
 * called by {@see Legacy_Storage_Migration}). The tree builder reads no
 * `uo-loop`: one that is not folded is not in the recipe tree.
 *
 * Reversibility: inverse SQL within the deprecation window restores the
 * original post types. See
 * `docs/superpowers/plans/2026-05-04-block-modifier-storage-table.md`.
 */
class Loop_To_Block_Migrator {

	/**
	 * Legacy watermark key. Retained as a constant so existing recipes
	 * with the flag stamped don't carry stale meta forever — the
	 * cleanup pass in {@see self::migrate()} clears it on first run.
	 *
	 * @var string
	 */
	const WATERMARK_KEY = '_loops_migrated_to_blocks';

	/**
	 * Block database store — owns the post-type rename + meta stamping for
	 * `uo-loop` → `uo-block`.
	 *
	 * @var Block_Store
	 */
	private Block_Store $block_store;

	/**
	 * Block-modifier database store — owns the post-type rename + meta
	 * stamping for `uo-loop-filter` → `uo-block-modifier`.
	 *
	 * @var Block_Modifier_Store
	 */
	private Block_Modifier_Store $modifier_store;

	/**
	 * Bridge for the per-recipe watermark flag.
	 *
	 * @var Recipe_Legacy_Meta_Store
	 */
	private Recipe_Legacy_Meta_Store $legacy_meta_store;

	/**
	 * Constructor.
	 *
	 * @param Block_Store                    $block_store        Block database store.
	 * @param Block_Modifier_Store           $modifier_store     Block-modifier database store.
	 * @param Recipe_Legacy_Meta_Store|null $legacy_meta_store Store for the recipe-level watermark; defaults to the WP post-meta impl.
	 */
	public function __construct(
		Block_Store $block_store,
		Block_Modifier_Store $modifier_store,
		?Recipe_Legacy_Meta_Store $legacy_meta_store = null
	) {
		$this->block_store       = $block_store;
		$this->modifier_store    = $modifier_store;
		$this->legacy_meta_store = $legacy_meta_store ?? new WP_Recipe_Legacy_Meta_Store();
	}

	/**
	 * Migrate a single recipe's loops + loop filters in place.
	 *
	 * No-op when the recipe has no loops.
	 *
	 * @param int $recipe_id Recipe post id.
	 *
	 * @return int[] IDs of posts that were renamed: the loops, then the loop filters.
	 * @throws \Exception The first refused write, once every other loop has been tried. A post whose rows or rename are not stored keeps its legacy type, and so does its loop.
	 */
	public function migrate( int $recipe_id ): array {
		if ( $recipe_id <= 0 ) {
			return array();
		}

		$filters_by_loop = array();
		foreach ( $this->find_recipe_loop_filter_ids( $recipe_id ) as $filter_id => $loop_id ) {
			$filters_by_loop[ $loop_id ][] = $filter_id;
		}
		$unfolded = $this->find_recipe_loop_ids( $recipe_id );

		$filters = array();
		$loops   = array();
		$failure = null;

		// One loop at a time, its filters before the loop itself. A loop
		// that fails is left as it is and the others still fold. Loops
		// already folded are here for a filter inserted after its loop folded.
		foreach ( array_unique( array_merge( $unfolded, array_keys( $filters_by_loop ) ) ) as $loop_id ) {
			try {
				foreach ( $filters_by_loop[ $loop_id ] ?? array() as $filter_id ) {
					$this->modifier_store->adopt_post(
						$filter_id,
						'loop_filter',
						$recipe_id,
						$loop_id,
						sprintf( 'recipe_%d:loop:%d:filter:%d', $recipe_id, $loop_id, $filter_id )
					);
					$filters[] = $filter_id;
				}

				if ( in_array( $loop_id, $unfolded, true ) ) {
					$this->block_store->adopt_post(
						$loop_id,
						Block_Type::LOOP,
						$recipe_id,
						sprintf( 'recipe_%d:loop:%d', $recipe_id, $loop_id )
					);
					$loops[] = $loop_id;
				}
			} catch ( \Exception $e ) {
				$failure = $failure ?? $e;
			}
		}

		if ( null !== $failure ) {
			throw $failure;
		}

		$this->legacy_meta_store->clear_flag( $recipe_id, self::WATERMARK_KEY );

		return array_merge( $loops, $filters );
	}

	/**
	 * Whether the recipe still holds a 7.x loop or loop filter row.
	 *
	 * Two reads and no write, for a caller that must not run {@see self::migrate()} on a recipe with nothing to
	 * fold: its watermark cleanup marks the recipe as changed and clears the recipe's stored tree.
	 *
	 * @since 8.2.0
	 *
	 * @param int $recipe_id Recipe post id.
	 *
	 * @return bool
	 */
	public function has_legacy_rows( int $recipe_id ): bool {
		return $recipe_id > 0
			&& ( array() !== $this->find_recipe_loop_ids( $recipe_id ) || array() !== $this->find_recipe_loop_filter_ids( $recipe_id ) );
	}

	/**
	 * Find every legacy `uo-loop` post under the given recipe.
	 *
	 * Direct WP query — `Loop_Db` exposes filtered helpers but not a "find
	 * loops by post_parent only" method. The migrator stays lean.
	 *
	 * @param int $recipe_id Recipe post id.
	 *
	 * @return int[]
	 */
	private function find_recipe_loop_ids( int $recipe_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => AUTOMATOR_POST_TYPE_LOOP,
				'post_parent'    => $recipe_id,
				'post_status'    => 'any',
				'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
				'fields'         => 'ids',
			)
		);

		return array_map( 'intval', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Find every `uo-loop-filter` post whose parent is a loop directly
	 * under the given recipe, regardless of whether the parent has been
	 * folded yet.
	 *
	 * The `OR` in the WHERE clause matches both shapes:
	 *
	 *  - `p.post_type = 'uo-loop'` — the legacy pre-fold state.
	 *  - `p.post_type = 'uo-block' AND block_type meta = 'loop'` — the
	 *    folded state.
	 *
	 * migrate() finds a loop's filters here while the loop is still a 7.x
	 * row (the first branch matches) and folds them before it. A filter
	 * whose loop is already folded, by a release before <version> or because
	 * the filter was inserted after its loop folded, is found under the
	 * folded parent (the second branch matches).
	 *
	 * @return array<int,int> Map of filter_id → parent_block_id (the loop's post id).
	 */
	private function find_recipe_loop_filter_ids( int $recipe_id ): array {
		global $wpdb;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration; joins posts and postmeta, and must read live rows.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT f.ID AS filter_id, f.post_parent AS block_id
				 FROM {$wpdb->posts} f
				 INNER JOIN {$wpdb->posts} p ON f.post_parent = p.ID
				 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'block_type'
				 WHERE f.post_type = %s
				   AND p.post_parent = %d
				   AND (
				        p.post_type = %s
				     OR ( p.post_type = 'uo-block' AND pm.meta_value = 'loop' )
				   )",
				AUTOMATOR_POST_TYPE_LOOP_FILTER,
				$recipe_id,
				AUTOMATOR_POST_TYPE_LOOP
			),
			ARRAY_A
		);
		// phpcs:enable

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ (int) $row['filter_id'] ] = (int) $row['block_id'];
		}

		return $out;
	}
}
