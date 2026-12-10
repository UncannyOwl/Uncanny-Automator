<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

/**
 * Class Supportcandy_Ticket_Queries
 *
 * Ticket counts and lists through SupportCandy's own WPSC_Ticket::find(), and
 * the site's closed statuses, for the conditions and loop filters.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_Ticket_Queries {

	/**
	 * Status ids the site treats as closed: SupportCandy's merged list of the
	 * general close status and the advanced closed list.
	 *
	 * get_closed_statuses() merges two options with no guard, so it is
	 * wrapped; it returns strings with gaps in the keys.
	 *
	 * @return int[]
	 */
	public function closed_status_ids() {

		if ( ! class_exists( '\WPSC_Functions' ) || ! method_exists( '\WPSC_Functions', 'get_closed_statuses' ) ) {
			return array();
		}

		try {
			$ids = \WPSC_Functions::get_closed_statuses();
		} catch ( \Throwable $e ) {
			return array();
		}

		return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	}

	/**
	 * Count active tickets matching the clauses, without loading any rows:
	 * find() computes `total_items` as an unpaginated count.
	 *
	 * @param array $clauses meta_query clauses, each array( slug, compare, val ).
	 *
	 * @return int
	 */
	public function count_tickets( array $clauses ) {

		$response = $this->query_tickets( $clauses, 1 );

		return absint( $response['total_items'] );
	}

	/**
	 * Run WPSC_Ticket::find() over active tickets with a meta_query built
	 * from the clauses; no clauses means every active ticket.
	 *
	 * The filter is SupportCandy's own DSL: a `meta_query` of slug / compare /
	 * val triples. Flat keys such as array( 'customer' => 5 ) are ignored.
	 *
	 * @param array $clauses
	 * @param int   $items_per_page 0 removes the LIMIT.
	 *
	 * @return array
	 */
	public function query_tickets( array $clauses, $items_per_page = 0 ) {

		$empty = array(
			'total_items' => 0,
			'results'     => array(),
		);

		if ( ! class_exists( '\WPSC_Ticket' ) || ! method_exists( '\WPSC_Ticket', 'find' ) ) {
			return $empty;
		}

		$filter = array( 'items_per_page' => absint( $items_per_page ) );

		$meta_query = array( 'relation' => 'AND' );

		foreach ( $clauses as $clause ) {
			if ( isset( $clause['slug'], $clause['compare'], $clause['val'] ) ) {
				$meta_query[] = $clause;
			}
		}

		if ( count( $meta_query ) > 1 ) {
			$filter['meta_query'] = $meta_query;
		}

		try {
			$response = \WPSC_Ticket::find( $filter );
		} catch ( \Throwable $e ) {
			return $empty;
		}

		if ( ! is_array( $response ) ) {
			return $empty;
		}

		return array(
			'total_items' => isset( $response['total_items'] ) ? absint( $response['total_items'] ) : 0,
			'results'     => isset( $response['results'] ) && is_array( $response['results'] ) ? $response['results'] : array(),
		);
	}

	/**
	 * One meta_query clause.
	 *
	 * @param string $slug
	 * @param string $compare
	 * @param mixed  $val
	 *
	 * @return array
	 */
	public function clause( $slug, $compare, $val ) {
		return array(
			'slug'    => $slug,
			'compare' => $compare,
			'val'     => $val,
		);
	}
}
