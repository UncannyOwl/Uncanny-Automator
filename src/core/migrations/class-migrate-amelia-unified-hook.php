<?php

namespace Uncanny_Automator\Migrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Migrate_Amelia_Unified_Hook.
 *
 * Points the Amelia "appointment booked" triggers at the unified hook
 * automator_amelia_appointment_booked. It ran from Amelia's integration
 * constructor on admin requests, so it depended on that class being built on
 * every request. Integrations now load only when their plugin is active, so it
 * runs here, once, whatever Amelia's state.
 *
 * A site that ran it already carries automator_amelia_triggers_unified_hook_migrated
 * and only records the migration as complete. The flag is still written, so a
 * site that moves back to an older version does not run it again.
 *
 * @since 8.3.0
 *
 * @package Uncanny_Automator
 */
class Migrate_Amelia_Unified_Hook extends Migration {

	/**
	 * The flag the constructor-run migration wrote.
	 */
	const MIGRATED_FLAG = 'automator_amelia_triggers_unified_hook_migrated';

	/**
	 * The unified hook.
	 */
	const NEW_HOOK = 'automator_amelia_appointment_booked';

	/**
	 * Trigger codes that move to the unified hook.
	 */
	const TRIGGER_CODES = array( 'AMELIA_APPOINTMENT_BOOKED', 'AMELIA_USER_APPOINTMENT_BOOKED' );

	/**
	 * __construct
	 *
	 * @return void
	 */
	public function __construct() {
		parent::__construct( 'amelia_triggers_unified_hook' );
	}

	/**
	 * conditions_met
	 *
	 * @return bool
	 */
	public function conditions_met() {
		return true;
	}

	/**
	 * migrate
	 *
	 * @return void
	 */
	public function migrate() {

		if ( '' !== automator_get_option( self::MIGRATED_FLAG, '', true ) ) {
			$this->complete();
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration; no WordPress API finds posts by a raw meta value across post types.
		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = 'code' AND meta_value IN (" . implode( ',', array_fill( 0, count( self::TRIGGER_CODES ), '%s' ) ) . ')',
				...self::TRIGGER_CODES
			)
		);

		// A lookup the database did not answer is not "no triggers": stay pending for a later request.
		if ( '' !== $wpdb->last_error ) {
			return;
		}

		if ( ! empty( $post_ids ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off migration; no WordPress API rewrites a meta key or value across posts.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = 'add_action' AND post_id IN (" . implode( ',', array_fill( 0, count( $post_ids ), '%d' ) ) . ')',
					array_merge( array( self::NEW_HOOK ), array_map( 'intval', $post_ids ) )
				)
			);

			if ( false === $updated ) {
				return;
			}
		}

		automator_add_option( self::MIGRATED_FLAG, time() );

		$this->complete();
	}
}

new Migrate_Amelia_Unified_Hook();
