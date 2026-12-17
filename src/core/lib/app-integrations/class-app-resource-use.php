<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * Class App_Resource_Use
 *
 * Which live recipes use an item an app's settings page lists (a spreadsheet, a calendar, a file, a form), and which
 * of the app's actions use it: what the Actions and Used by cells of the Google settings tables show.
 *
 * An action stores the item it works on in one of its own meta keys. A page names the app's action codes, the meta
 * keys each stores an item in and a short name for each code ({@see self::for_items()}). The read is bounded by
 * construction, however many recipes use an item:
 *
 * - One grouped query reads, for the listed items, each live action's recipe, so the counts and the exact total of
 *   recipes come from three small columns per distinct (item, key, code, recipe) and never from the actions
 *   themselves. There is no query for each action or item. The trimming to the first recipes is done in PHP, so
 *   MySQL 8's window functions are not needed.
 * - One query primes the titles of the recipes shown, at most {@see self::LIMIT} for each item.
 *
 * "Live" is the manifest's meaning: a published action whose recipe is published, the action either a direct child of
 * the recipe or nested under a `uo-block` row (a loop or filter block) stamped with that recipe's id
 * ({@see \Uncanny_Automator\Recipe_Manifest}). Draft recipes and draft actions are left out. An action whose item is
 * chosen by a token holds no item id, so it is tied to no item.
 *
 * A trigger's use comes from the trigger targets the page already reads (the Trigger_Index behind
 * `recipes_from_trigger_code()`): the page passes each item's live trigger recipes, and they are merged into the same
 * shape, with the use label "Trigger", at no query.
 *
 * The result of a call is kept for the request, and forgotten whenever Trigger_Index is: when a recipe, an action or a
 * trigger is saved, changes status or is deleted.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class App_Resource_Use {

	/**
	 * The most recipes the read names for an item.
	 */
	public const LIMIT = 50;

	/**
	 * The results kept for this request, by the call that asked.
	 *
	 * @var array<string, array>
	 */
	private static $kept = array();

	/**
	 * For each item, the live actions that use it and the live recipes behind them.
	 *
	 * `$actions` names each action code of the app with its short name, and the meta keys the action stores an item
	 * in: `array( 'SHEET_ADD_ROW_V2' => array( 'label' => 'Create a row', 'meta' => 'GSSPREADSHEET' ) )`; `meta` is a
	 * key or a list of keys.
	 *
	 * @param array<string, array{label: string, meta: string|string[]}> $actions  The app's actions, by code.
	 * @param string[]                                                   $ids      The listed items' ids.
	 * @param array<string, int[]>                                       $triggers The live recipes with a trigger on an item, by item id.
	 *
	 * @return array<string, array{actions: array<string, int>, action_total: int, triggers: int, recipes: array<int, array{id: int, title: string, url: string, use: string}>, total: int, more_url: string}> By item id.
	 */
	public function for_items( array $actions, array $ids, array $triggers = array() ) {
		$ids = array_values( array_unique( array_map( 'strval', $ids ) ) );
		$key = md5( (string) wp_json_encode( array( $actions, $ids, $triggers ) ) );

		if ( isset( self::$kept[ $key ] ) ) {
			return self::$kept[ $key ];
		}
		self::hook();

		$keys     = array();
		$all_keys = array();
		foreach ( $actions as $code => $action ) {
			$keys[ (string) $code ] = array_values( array_map( 'strval', (array) ( $action['meta'] ?? array() ) ) );
			$all_keys               = array_merge( $all_keys, $keys[ (string) $code ] );
		}

		$uses = array();
		foreach ( $ids as $id ) {
			$uses[ $id ] = array(
				'actions' => array(),
				'recipes' => array(),
			);
		}

		foreach ( $this->rows( array_keys( $keys ), array_values( array_unique( $all_keys ) ), $ids ) as $row ) {
			$id = (string) $row->item;
			if ( ! isset( $uses[ $id ] ) || ! in_array( (string) $row->item_key, $keys[ (string) $row->code ] ?? array(), true ) ) {
				continue;
			}
			$recipe = (int) $row->recipe_id;
			$code   = (string) $row->code;

			$uses[ $id ]['actions'][ $code ]                     = ( $uses[ $id ]['actions'][ $code ] ?? 0 ) + (int) $row->actions;
			$uses[ $id ]['recipes'][ $recipe ]['codes'][ $code ] = $code;
		}

		$result             = $this->answer( $uses, $actions, $triggers );
		self::$kept[ $key ] = $result;

		return $result;
	}

	/**
	 * For each action code, the live actions of it and the live recipes behind them: the table of an app whose
	 * actions use no listed item (Google Meet, Gmail, Google Contacts).
	 *
	 * @param array<string, string> $labels The app's action codes, each with its short name.
	 *
	 * @return array<string, array{actions: array<string, int>, action_total: int, triggers: int, recipes: array<int, array{id: int, title: string, url: string, use: string}>, total: int, more_url: string}> By action code.
	 */
	public function for_codes( array $labels ) {
		$key = md5( (string) wp_json_encode( array( 'codes', $labels ) ) );

		if ( isset( self::$kept[ $key ] ) ) {
			return self::$kept[ $key ];
		}
		self::hook();

		$uses    = array();
		$actions = array();
		foreach ( $labels as $code => $label ) {
			$uses[ (string) $code ]    = array(
				'actions' => array(),
				'recipes' => array(),
			);
			$actions[ (string) $code ] = array( 'label' => $label );
		}

		foreach ( $this->rows( array_map( 'strval', array_keys( $labels ) ), array(), array() ) as $row ) {
			$code = (string) $row->code;
			if ( ! isset( $uses[ $code ] ) ) {
				continue;
			}
			$recipe = (int) $row->recipe_id;

			$uses[ $code ]['actions'][ $code ]                     = ( $uses[ $code ]['actions'][ $code ] ?? 0 ) + (int) $row->actions;
			$uses[ $code ]['recipes'][ $recipe ]['codes'][ $code ] = $code;
		}

		$result             = $this->answer( $uses, $actions, array() );
		self::$kept[ $key ] = $result;

		return $result;
	}

	/**
	 * Forget what this request has read: a recipe, an action or a trigger changed.
	 *
	 * @return void
	 */
	public static function forget() {
		self::$kept = array();
	}

	/**
	 * Forget the kept results whenever Trigger_Index is rebuilt or invalidated.
	 *
	 * @return void
	 */
	private static function hook() {
		if ( false !== has_action( 'transition_post_status', array( self::class, 'forget' ) ) ) {
			return;
		}

		foreach ( array( 'transition_post_status', 'after_delete_post', 'automator_event_recipe_changed', 'activated_plugin', 'deactivated_plugin' ) as $hook ) {
			add_action( $hook, array( self::class, 'forget' ), 1, 0 );
		}
	}

	/**
	 * The merge of each item's action recipes and trigger recipes, cut to the first {@see self::LIMIT} recipes, with their titles.
	 *
	 * @param array<string, array{actions: array<string, int>, recipes: array<int, array{codes: array<string, string>}>}> $uses What the actions read.
	 * @param array<string, array>                                                                        $actions  The app's actions, by code.
	 * @param array<string, int[]>                                                                        $triggers The live trigger recipes, by item id.
	 *
	 * @return array
	 */
	private function answer( array $uses, array $actions, array $triggers ) {
		$shown = array();
		$out   = array();

		foreach ( $uses as $id => $use ) {
			$trigger_recipes = array_values( array_unique( array_map( 'intval', (array) ( $triggers[ $id ] ?? array() ) ) ) );
			$recipes         = $use['recipes'];
			foreach ( $trigger_recipes as $recipe ) {
				$recipes[ $recipe ]['trigger'] = true;
			}
			ksort( $recipes, SORT_NUMERIC );

			$first = array_slice( $recipes, 0, self::LIMIT, true );
			foreach ( array_keys( $first ) as $recipe ) {
				$shown[ $recipe ] = true;
			}

			$out[ (string) $id ] = array(
				'actions'      => $use['actions'],
				'action_total' => array_sum( $use['actions'] ),
				'triggers'     => count( $trigger_recipes ),
				'recipes'      => $first,
				'total'        => count( $recipes ),
				'more_url'     => count( $recipes ) > self::LIMIT ? admin_url( 'edit.php?post_type=' . AUTOMATOR_POST_TYPE_RECIPE ) : '',
			);
		}

		$titles = $this->titles( array_keys( $shown ) );

		foreach ( $out as $id => $item ) {
			$named = array();
			foreach ( $item['recipes'] as $recipe => $recipe_use ) {
				$uses_of = array();
				if ( ! empty( $recipe_use['trigger'] ) ) {
					$uses_of[] = esc_html_x( 'Trigger', 'App resource use', 'uncanny-automator' );
				}
				foreach ( (array) ( $recipe_use['codes'] ?? array() ) as $code ) {
					$label = (string) ( $actions[ $code ]['label'] ?? $code );
					if ( ! in_array( $label, $uses_of, true ) ) {
						$uses_of[] = $label;
					}
				}

				$named[] = array(
					'id'    => (int) $recipe,
					'title' => $titles[ $recipe ],
					'url'   => admin_url( 'post.php?post=' . absint( $recipe ) . '&action=edit' ),
					'use'   => implode( ', ', $uses_of ),
				);
			}
			$out[ $id ]['recipes'] = $named;
		}

		return $out;
	}

	/**
	 * The titles of recipes, by id, in one query; "Recipe #id" for one without a title.
	 *
	 * @param int[] $ids Recipe ids.
	 *
	 * @return array<int, string>
	 */
	private function titles( array $ids ) {
		if ( array() === $ids ) {
			return array();
		}

		_prime_post_caches( $ids, false, false );

		$titles = array();
		foreach ( $ids as $id ) {
			$title         = wp_strip_all_tags( (string) get_the_title( $id ) );
			$titles[ $id ] = '' !== $title
				? $title
				/* translators: %d: The recipe's id. */
				: sprintf( esc_html_x( 'Recipe #%d', 'App resource use', 'uncanny-automator' ), $id );
		}

		return $titles;
	}

	/**
	 * One row for each distinct (item, meta key, action code, live recipe) that holds a listed item: how many actions
	 * it is. With no ids, one row for each (action code, live recipe).
	 *
	 * The recipe of an action is its parent when that is a published recipe, else the recipe stamped on its parent
	 * block (`recipe_id`), however deep the block sits.
	 *
	 * @param string[] $codes The action codes.
	 * @param string[] $keys  The meta keys an item may be stored in.
	 * @param string[] $ids   The items' ids; none for an app whose actions use no item.
	 *
	 * @return object[] Rows with item, item_key, code, recipe_id and actions.
	 */
	private function rows( array $codes, array $keys, array $ids ) {
		if ( array() === $codes || ( array() !== $keys && array() === $ids ) || ( array() === $keys && array() !== $ids ) ) {
			return array();
		}

		global $wpdb;

		$with_item = array() !== $ids;
		$select    = "'' AS item, '' AS item_key";
		$join_item = '';
		$group     = 'code_meta.meta_value, recipe_id';
		$order     = 'recipe_id';
		$params    = array_values( $codes );

		if ( $with_item ) {
			$select    = 'item_meta.meta_value AS item, item_meta.meta_key AS item_key';
			$join_item = ' INNER JOIN ' . $wpdb->postmeta . ' item_meta ON item_meta.post_id = action.ID'
				. ' AND item_meta.meta_key IN (' . $this->placeholders( $keys ) . ')'
				. ' AND item_meta.meta_value IN (' . $this->placeholders( $ids ) . ')';
			$group     = 'item_meta.meta_value, item_meta.meta_key, code_meta.meta_value, recipe_id';
			$order     = 'item_meta.meta_value, recipe_id';
			$params    = array_merge( $params, array_values( $keys ), array_values( $ids ) );
		}

		$params = array_merge( $params, array( AUTOMATOR_POST_TYPE_RECIPE, AUTOMATOR_POST_TYPE_BLOCK, AUTOMATOR_POST_TYPE_RECIPE, AUTOMATOR_POST_TYPE_ACTION ) );

		$query = 'SELECT ' . $select . ', code_meta.meta_value AS code, COALESCE( direct_recipe.ID, nested_recipe.ID ) AS recipe_id, COUNT( DISTINCT action.ID ) AS actions'
			. ' FROM ' . $wpdb->posts . ' action'
			. ' INNER JOIN ' . $wpdb->postmeta . " code_meta ON code_meta.post_id = action.ID AND code_meta.meta_key = 'code'"
			. ' AND code_meta.meta_value IN (' . $this->placeholders( $codes ) . ')'
			. $join_item
			. ' LEFT JOIN ' . $wpdb->posts . " direct_recipe ON direct_recipe.ID = action.post_parent AND direct_recipe.post_type = %s AND direct_recipe.post_status = 'publish'"
			. ' LEFT JOIN ' . $wpdb->posts . " block ON block.ID = action.post_parent AND block.post_type = %s AND block.post_status = 'publish'"
			. ' LEFT JOIN ' . $wpdb->postmeta . " block_recipe ON block_recipe.post_id = block.ID AND block_recipe.meta_key = 'recipe_id'"
			. ' LEFT JOIN ' . $wpdb->posts . " nested_recipe ON nested_recipe.ID = block_recipe.meta_value AND nested_recipe.post_type = %s AND nested_recipe.post_status = 'publish'"
			. " WHERE action.post_type = %s AND action.post_status = 'publish' AND COALESCE( direct_recipe.ID, nested_recipe.ID ) IS NOT NULL"
			. ' GROUP BY ' . $group
			. ' ORDER BY ' . $order;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Joins core posts and postmeta, which no WordPress API returns, and the page needs it live; $query holds only $wpdb's table names, column lists and a %s for every value.
		return (array) $wpdb->get_results( $wpdb->prepare( $query, $params ), OBJECT );
	}

	/**
	 * One `%s` placeholder for each value, comma separated.
	 *
	 * @param array $values The values.
	 *
	 * @return string
	 */
	private function placeholders( array $values ) {
		return implode( ', ', array_fill( 0, count( $values ), '%s' ) );
	}
}
