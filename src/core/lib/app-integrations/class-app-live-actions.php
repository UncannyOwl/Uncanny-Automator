<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * The live actions of some codes: published actions in published recipes,
 * with their saved fields. What an app hands {@see App_Local_Token_Retirement}
 * as the action codes and resources its live recipes use.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class App_Live_Actions {

	/**
	 * @param string[] $codes Action codes.
	 *
	 * @return array<int, array{recipe_id: int, action_id: int, code: string, meta: array<string, mixed>}> In action id order.
	 */
	public static function of( array $codes ): array {

		if ( array() === $codes ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'      => AUTOMATOR_POST_TYPE_ACTION,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => 'code',
						'value'   => array_values( $codes ),
						'compare' => 'IN',
					),
				),
			)
		);

		$actions = array();
		foreach ( $ids as $id ) {
			$recipe = (int) wp_get_post_parent_id( $id );
			if ( 0 === $recipe || AUTOMATOR_POST_TYPE_RECIPE !== get_post_type( $recipe ) || 'publish' !== get_post_status( $recipe ) ) {
				continue;
			}

			$meta = array();
			foreach ( (array) get_post_meta( $id ) as $key => $values ) {
				$meta[ (string) $key ] = is_array( $values ) ? ( $values[0] ?? '' ) : $values;
			}

			$actions[] = array(
				'recipe_id' => $recipe,
				'action_id' => (int) $id,
				'code'      => (string) ( $meta['code'] ?? '' ),
				'meta'      => $meta,
			);
		}

		return $actions;
	}
}
