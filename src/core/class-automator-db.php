<?php
// phpcs:disable WordPress.DB
namespace Uncanny_Automator;

/**
 * This class is used to run any configurations before the plugin is initialized
 *
 * @package Uncanny_Automator
 */
class Automator_DB {

	/**
	 * The instance of the class
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      \Uncanny_Automator\Automator_DB
	 */
	private static $instance;

	/**
	 * Seconds a request waits for another request that is changing Automator's tables.
	 *
	 * An upgrade takes well under a second. A request still waiting after this long changes no
	 * table and carries on, so two requests never run the same CREATE or ALTER at once.
	 *
	 * @since 8.0.0
	 *
	 * @var int
	 */
	const SCHEMA_LOCK_WAIT = 10;

	/**
	 * How many table changes this request is running inside one another under the schema lock.
	 *
	 * activation() holds the lock while it calls create_tables(), which takes it too.
	 *
	 * @since 8.0.0
	 *
	 * @var int
	 */
	private static $schema_lock_depth = 0;

	/**
	 * Whether this request holds the database server's named lock. False while the depth is
	 * above zero only on a server that can't take named locks.
	 *
	 * @since 8.0.0
	 *
	 * @var bool
	 */
	private static $schema_lock_held = false;

	/**
	 *
	 */
	public function __construct() {
		add_action( 'automator_daily_healthcheck', array( __CLASS__, 'fix_automator_db_tables' ) );
		add_action( 'uap_options_migration', array( __CLASS__, 'uap_options_migration_func' ) );
	}

	/**
	 * Creates singleton instance of class
	 *
	 * @return Automator_DB $instance
	 * @since 1.0.0
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Validates if all Automator tables exists
	 *
	 * @param false $execute
	 *
	 * @return array
	 * @since 3.0
	 */
	public static function verify_base_tables( $execute = false ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		if ( $execute ) {
			self::create_tables();
			self::create_views();
		}

		$queries        = dbDelta( self::get_schema(), false );
		$missing_tables = array();

		foreach ( $queries as $table_name => $result ) {
			if ( "Created table $table_name" === $result ) {
				$missing_tables[] = $table_name;
			}
		}

		if ( 0 < count( $missing_tables ) ) {
			automator_update_option( 'automator_schema_missing_tables', $missing_tables );
		} else {
			automator_update_option( 'uap_database_version', AUTOMATOR_DATABASE_VERSION );
			automator_delete_option( 'automator_schema_missing_tables' );
			automator_delete_option( 'automator_schema_missing_views' );
		}

		return apply_filters( 'automator_db_missing_tables', $missing_tables );
	}

	/**
	 * @return array
	 */
	public static function verify_base_views() {
		$missing_views = self::all_views( true );

		if ( ! empty( $missing_views ) ) {
			automator_update_option( 'automator_schema_missing_views', $missing_views );
		}

		return $missing_views;
	}

	/**
	 * Return create queries for Automator tables
	 *
	 * @return string
	 * @since 3.0
	 */
	public static function get_schema() {

		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		// Automator Recipe log
		$tbl_recipe_log = $wpdb->prefix . 'uap_recipe_log';
		// Automator Recipe log meta.
		$tbl_recipe_log_meta = $wpdb->prefix . 'uap_recipe_log_meta';
		// Automator trigger log.
		$tbl_trigger_log = $wpdb->prefix . 'uap_trigger_log';
		// Automator trigger meta data log
		$tbl_trigger_log_meta = $wpdb->prefix . 'uap_trigger_log_meta';
		// Automator Action log
		$tbl_action_log = $wpdb->prefix . 'uap_action_log';
		// Automator action meta data log
		$tbl_action_log_meta = $wpdb->prefix . 'uap_action_log_meta';
		// Tokens log
		$tbl_tokens_log = $wpdb->prefix . 'uap_tokens_log';
		// API retries log
		$tbl_api_response_log = $wpdb->prefix . 'uap_api_log_response';
		// API logs tables.
		$tbl_api_log = $wpdb->prefix . 'uap_api_log';
		// Count recipe runs
		$tbl_recipe_counts = $wpdb->prefix . 'uap_recipe_count';
		// Automator options
		$tbl_automator_options = $wpdb->prefix . 'uap_options';
		// Automator throttle.
		$tbl_automator_throttle = $wpdb->prefix . 'uap_recipe_throttle_log';
		// Automator error log
		$tbl_error_log = $wpdb->prefix . 'uap_error_log';
		// Automator run snapshots
		$tbl_run_snapshots = $wpdb->prefix . 'uap_run_snapshots';
		// Async job tracking — platform 202-async dispatches awaiting callback.
		$tbl_async_jobs = $wpdb->prefix . 'uap_async_jobs';
		// Connections registry for /v3/* integrations (coexists with legacy
		// per-integration uap_options entries; see automator-platform-alignment
		// Task 2 + platform Plan 02b coexistence ADR).
		$tbl_connections = $wpdb->prefix . 'uap_connections';
		// Durable ingress inbox — platform callback batches (async
		// completions + vendor events) land here BEFORE processing; the
		// drain consumes rows so a mid-request fatal is retried instead
		// of lost. Mirrors the platform's callback_outbox.
		$tbl_platform_inbox = $wpdb->prefix . 'uap_platform_inbox';
		// The runs each app event (an inbox vendor_event row) started.
		$tbl_platform_inbox_runs = $wpdb->prefix . 'uap_platform_inbox_runs';

		return "CREATE TABLE {$tbl_recipe_log} (
`ID` bigint unsigned NOT NULL auto_increment,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`user_id` bigint unsigned NOT NULL,
`automator_recipe_id` bigint unsigned NOT NULL,
`log_number` bigint unsigned,
`completed` tinyint(1) NOT NULL,
`run_number` mediumint unsigned NOT NULL DEFAULT 1,
PRIMARY KEY  (`ID`),
KEY completed (`completed`),
KEY user_id (`user_id`),
KEY automator_recipe_id (`automator_recipe_id`),
KEY recipe_completed (`automator_recipe_id`, `completed`),
KEY date_completed (`date_time`, `completed`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_recipe_log_meta} (
`ID` bigint NOT NULL AUTO_INCREMENT,
`user_id` bigint NOT NULL,
`recipe_id` bigint NOT NULL,
`recipe_log_id` bigint NOT NULL,
`meta_key` varchar(255) NOT NULL,
`meta_value` longtext NOT NULL,
PRIMARY KEY (`ID`),
KEY recipe_id (`recipe_id`),
KEY user_id (`user_id`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_tokens_log} (
`ID` bigint NOT NULL AUTO_INCREMENT,
`recipe_id` bigint NOT NULL,
`recipe_log_id` bigint NOT NULL,
`run_number` bigint NOT NULL,
`tokens_record` longtext NOT NULL,
`date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY (`ID`),
KEY recipe_id (`recipe_id`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_api_response_log} (
`ID` bigint NOT NULL AUTO_INCREMENT,
`api_log_id` bigint NOT NULL,
`item_log_id` bigint NOT NULL,
`result` varchar(255) NOT NULL,
`message` text NOT NULL,
`date_added` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
PRIMARY KEY (`ID`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_trigger_log} (
`ID` bigint unsigned NOT NULL auto_increment,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`user_id` bigint unsigned NOT NULL,
`automator_trigger_id` bigint unsigned NOT NULL,
`automator_recipe_id` bigint unsigned NOT NULL,
`automator_recipe_log_id` bigint unsigned NULL,
`completed` tinyint(1) unsigned NOT NULL,
PRIMARY KEY  (`ID`),
KEY user_id (`user_id`),
KEY completed (`completed`),
KEY automator_recipe_id (`automator_recipe_id`),
KEY automator_trigger_id (`automator_trigger_id`),
KEY automator_recipe_log_id (`automator_recipe_log_id`),
KEY trigger_completed (`automator_trigger_id`, `completed`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_trigger_log_meta} (
`ID` bigint unsigned NOT NULL auto_increment,
`user_id` bigint unsigned NOT NULL,
`automator_trigger_log_id` bigint unsigned NULL,
`automator_trigger_id` bigint unsigned NOT NULL,
`meta_key` varchar(255) DEFAULT '' NOT NULL,
`meta_value` longtext NULL,
`run_number` mediumint unsigned NOT NULL DEFAULT 1,
`run_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY  (`ID`),
KEY user_id (`user_id`),
KEY run_number (`run_number`),
KEY automator_trigger_id (`automator_trigger_id`),
KEY automator_trigger_log_id (`automator_trigger_log_id`),
KEY meta_key (meta_key(20))
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_action_log} (
`ID` bigint unsigned NOT NULL auto_increment,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`user_id` bigint unsigned NOT NULL,
`automator_action_id` bigint unsigned NOT NULL,
`automator_recipe_id` bigint unsigned NOT NULL,
`automator_recipe_log_id` bigint unsigned NULL,
`completed` tinyint(1) unsigned NOT NULL,
`error_message` longtext NULL,
PRIMARY KEY  (`ID`),
KEY user_id (`user_id`),
KEY completed (`completed`),
KEY automator_action_id (`automator_action_id`),
KEY automator_recipe_log_id (`automator_recipe_log_id`),
KEY automator_recipe_id (`automator_recipe_id`),
KEY action_completed (`automator_action_id`, `completed`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_action_log_meta} (
`ID` bigint unsigned NOT NULL auto_increment,
`user_id` bigint unsigned NOT NULL,
`automator_action_log_id` bigint unsigned NULL,
`automator_action_id` bigint unsigned NOT NULL,
`meta_key` varchar(255) DEFAULT '' NOT NULL,
`meta_value` longtext NULL,
PRIMARY KEY  (`ID`),
KEY user_id (`user_id`),
KEY automator_action_log_id (`automator_action_log_id`),
KEY automator_action_id (`automator_action_id`),
KEY meta_key (meta_key(20))
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_api_log} (
`ID` bigint unsigned NOT NULL auto_increment,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`type` varchar(255) DEFAULT '' NOT NULL,
`recipe_log_id` bigint unsigned NOT NULL,
`item_log_id` bigint unsigned NOT NULL,
`endpoint` varchar(255) DEFAULT '' NULL,
`params` longtext NULL,
`request` longtext NULL,
`response` longtext NULL,
`status` varchar(255) DEFAULT '' NULL,
`price` bigint unsigned NULL,
`balance` bigint unsigned NULL,
`time_spent` bigint unsigned NULL,
`notes` longtext NULL,
PRIMARY KEY  (`ID`),
KEY item_log_id (`item_log_id`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_recipe_counts} (
`ID` bigint unsigned NOT NULL auto_increment,
`recipe_id` bigint unsigned NOT NULL,
`runs` bigint unsigned DEFAULT 0 NOT NULL,
PRIMARY KEY  (`ID`),
UNIQUE KEY recipe_id (`recipe_id`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_automator_options} (
`option_id` bigint unsigned NOT NULL AUTO_INCREMENT,
`option_name` varchar(191) NOT NULL DEFAULT '',
`option_value` longtext NOT NULL,
`autoload` varchar(8) NOT NULL DEFAULT 'yes',
`type` varchar(10) NOT NULL DEFAULT 'string',
PRIMARY KEY (`option_id`),
UNIQUE KEY `option_name` (`option_name`),
KEY `autoload` (`autoload`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_automator_throttle} (
`ID` bigint unsigned NOT NULL auto_increment,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`user_id` bigint unsigned NOT NULL,
`recipe_id` bigint unsigned NOT NULL,
`meta_key` varchar(255) NOT NULL,
`last_run` int unsigned NOT NULL,
PRIMARY KEY (`ID`),
UNIQUE KEY `user_recipe_key` (`user_id`,`recipe_id`,`meta_key`),
KEY `cleanup` (`last_run`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_error_log} (
`ID` bigint unsigned NOT NULL auto_increment,
`recipe_log_id` bigint unsigned NOT NULL,
`action_log_id` bigint unsigned NULL,
`item_type` varchar(20) DEFAULT 'action' NOT NULL,
`error_code` varchar(50) DEFAULT '' NOT NULL,
`error_message` longtext NULL,
`is_actionable` tinyint(1) unsigned NOT NULL DEFAULT 1,
`error_context` longtext NULL,
`date_time` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
PRIMARY KEY  (`ID`),
KEY recipe_log_id (`recipe_log_id`),
KEY action_log_id (`action_log_id`),
KEY error_code (`error_code`),
KEY actionable_by_recipe (`recipe_log_id`, `is_actionable`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_run_snapshots} (
`ID` bigint unsigned NOT NULL auto_increment,
`recipe_log_id` bigint unsigned NOT NULL,
`recipe_id` bigint unsigned NOT NULL,
`user_id` bigint unsigned NOT NULL,
`snapshot_data` longblob NOT NULL,
`checksum` char(32) NOT NULL,
`created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`expires_at` TIMESTAMP NOT NULL,
PRIMARY KEY  (`ID`),
UNIQUE KEY recipe_log_id (`recipe_log_id`),
KEY expires_at (`expires_at`),
KEY recipe_user (`recipe_id`, `user_id`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_async_jobs} (
`ID` bigint unsigned NOT NULL auto_increment,
`job_id` varchar(191) NOT NULL,
`idempotency_key` varchar(64) NOT NULL DEFAULT '',
`action_log_id` bigint unsigned NOT NULL,
`action_id` bigint unsigned NOT NULL DEFAULT 0,
`recipe_log_id` bigint unsigned NULL,
`recipe_id` bigint unsigned NULL,
`user_id` bigint unsigned NULL,
`integration_code` varchar(64) NOT NULL DEFAULT '',
`parsed` longtext NULL,
`remembered` longtext NULL,
`status` varchar(16) NOT NULL DEFAULT 'open',
`source` varchar(16) NOT NULL DEFAULT '',
`dispatched_at` datetime NULL,
`claimed_at` datetime NULL,
`redrives` smallint unsigned NOT NULL DEFAULT 0,
`finished_at` datetime NULL,
`origin` varchar(16) NOT NULL DEFAULT 'platform',
`connection_id` varchar(64) NOT NULL DEFAULT '',
PRIMARY KEY  (`ID`),
UNIQUE KEY job_id (`job_id`),
KEY idempotency_key (`idempotency_key`),
KEY action_log_id (`action_log_id`),
KEY run_action (`recipe_log_id`, `action_id`),
KEY status_dispatched (`status`, `dispatched_at`),
KEY status_claimed (`status`, `claimed_at`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_connections} (
`id` bigint unsigned NOT NULL auto_increment,
`connection_id` varchar(64) NOT NULL,
`connection_signature` varchar(255) DEFAULT NULL,
`identity_id` varchar(64) DEFAULT NULL,
`integration` varchar(64) NOT NULL,
`label` varchar(255) DEFAULT NULL,
`platform_version` varchar(8) NOT NULL DEFAULT 'v2',
`metadata` longtext DEFAULT NULL,
`status` varchar(16) NOT NULL DEFAULT 'active',
`is_default` tinyint(1) NOT NULL DEFAULT 0,
`created_at` datetime NOT NULL,
`updated_at` datetime NOT NULL,
`last_used_at` datetime DEFAULT NULL,
PRIMARY KEY (`id`),
UNIQUE KEY uq_connection_id (`connection_id`),
UNIQUE KEY uq_integration_identity (`integration`, `identity_id`),
KEY idx_integration_status (`integration`, `status`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_platform_inbox} (
`ID` bigint unsigned NOT NULL auto_increment,
`payload_type` varchar(64) NOT NULL,
`integration` varchar(64) NOT NULL DEFAULT '',
`recipe_log_id` bigint unsigned NOT NULL DEFAULT 0,
`run_node_id` bigint unsigned NULL,
`job_id` varchar(191) NOT NULL,
`payload` longtext NOT NULL,
`search_text` longtext NULL,
`status` varchar(16) NOT NULL DEFAULT 'pending',
`claim_token` varchar(64) NOT NULL DEFAULT '',
`attempts` smallint unsigned NOT NULL DEFAULT 0,
`platform_received_at` DATETIME NULL,
`received_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
`last_attempt_at` TIMESTAMP NULL,
`error_message` longtext NULL,
PRIMARY KEY  (`ID`),
UNIQUE KEY uniq_event (`job_id`, `payload_type`),
KEY pending_drain (`recipe_log_id`, `status`, `platform_received_at`),
KEY recovery_scan (`status`, `last_attempt_at`),
KEY retention_scan (`received_at`),
KEY claim_token (`claim_token`),
KEY app_events (`payload_type`, `received_at`),
KEY app_event_integration (`payload_type`, `integration`, `received_at`)
) ENGINE=InnoDB {$charset_collate};
CREATE TABLE {$tbl_platform_inbox_runs} (
`inbox_id` bigint unsigned NOT NULL,
`recipe_log_id` bigint unsigned NOT NULL,
PRIMARY KEY  (`inbox_id`, `recipe_log_id`),
KEY recipe_log_id (`recipe_log_id`)
) ENGINE=InnoDB {$charset_collate};
";
	}

	/**
	 * The code that runs during plugin activation.
	 *
	 * Update DB code to use InnoDB Engine instead of MyISAM.
	 * Indexes updated
	 *
	 * @since    1.0.0
	 * @version  2.5
	 * @author   Saad
	 *
	 * @return bool Whether this request brought the tables to this version's schema. False when
	 *              they were current already, when another request upgraded them while this one
	 *              waited, and when another request is still upgrading them after the wait.
	 */
	public static function activation() {

		do_action( 'automator_activation_before' );

		self::record_installed_date();

		$db_version = automator_get_option( 'uap_database_version', null );

		self::async_wp_options_migration();

		if ( null !== $db_version && (string) AUTOMATOR_DATABASE_VERSION === (string) $db_version ) {
			// bail. No db upgrade needed!
			return false;
		}

		if ( ! self::upgrade_schema() ) {
			return false;
		}

		do_action( 'automator_activation_after' );

		return true;
	}

	/**
	 * Record when Automator was first installed, once.
	 *
	 * activation() runs on every reactivation and every database version bump; the date the
	 * notifications and the create-recipe reminder count from must stay the first install's.
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	private static function record_installed_date() {

		$over_time = automator_get_option( 'automator_over_time', array() );

		if ( is_array( $over_time ) && ! empty( $over_time['installed_date'] ) ) {
			return;
		}

		$over_time                   = is_array( $over_time ) ? $over_time : array();
		$over_time['installed_date'] = time();

		automator_update_option( 'automator_over_time', $over_time );
	}

	/**
	 * Bring the tables to this version's schema, one request at a time.
	 *
	 * On the first request after the files change, several requests can find the old database
	 * version at once. Each one takes the schema lock first; a request that finds another one
	 * upgrading waits for it, then reads the version again and finds nothing left to do. So one
	 * request runs the CREATE and ALTER statements, and the others log no "already exists" or
	 * "Duplicate key name" error.
	 *
	 * @since 8.0.0
	 *
	 * @return bool Whether this request upgraded the tables.
	 */
	private static function upgrade_schema() {

		if ( ! self::acquire_schema_lock() ) {
			return false;
		}

		try {
			// Another request finished the upgrade while this one waited for the lock.
			if ( (string) AUTOMATOR_DATABASE_VERSION === (string) automator_get_option( 'uap_database_version', null, true ) ) {
				return false;
			}

			// 7.3.0: Deduplicate uap_recipe_count rows before adding UNIQUE KEY.
			// dbDelta will fail to upgrade KEY→UNIQUE KEY if duplicates exist.
			self::deduplicate_recipe_count();

			// 7.3.0: Upgrade the legacy non-unique index in place. dbDelta NEVER
			// drops indexes, so on upgraded sites it emits ADD UNIQUE KEY while
			// the old KEY of the same name still exists — MySQL rejects it with
			// "Duplicate key name 'recipe_id'" on every DB-version bump, and the
			// unique key (which insert_recipe_count()'s INSERT IGNORE relies on
			// to dedupe) never lands.
			self::upgrade_recipe_count_unique_key();

			// 8.0.0: closures are gone; their log tables go with them.
			self::drop_closure_log_tables();

			// 8.0.0: run the loop fold again on the next init. A site that went back to 7.x and
			// upgraded again holds loops 7.x wrote after the first fold.
			\Uncanny_Automator\App\Recipe_Builder\Block\Migration\Loop_Fold_Bulk_Migration::rearm();

			self::create_tables();

			return true;
		} finally {
			self::release_schema_lock();
		}
	}

	/**
	 * Take the schema lock, waiting up to SCHEMA_LOCK_WAIT seconds for a request that holds it.
	 *
	 * The lock is the database server's named lock, so it holds across PHP processes and web
	 * servers, and the server frees it if the request dies. A server that can't take named locks
	 * answers NULL; the change then runs without the lock, as it did before the lock existed.
	 *
	 * @since 8.0.0
	 *
	 * @return bool False when another request still holds the lock after the wait.
	 */
	private static function acquire_schema_lock() {

		if ( 0 < self::$schema_lock_depth ) {
			++self::$schema_lock_depth;

			return true;
		}

		global $wpdb;

		$suppressed = $wpdb->suppress_errors();
		$acquired   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::schema_lock_name(), self::SCHEMA_LOCK_WAIT ) );
		$wpdb->suppress_errors( $suppressed );

		if ( '0' === (string) $acquired ) {
			return false;
		}

		self::$schema_lock_held  = ( '1' === (string) $acquired );
		self::$schema_lock_depth = 1;

		return true;
	}

	/**
	 * Give the schema lock back once the outermost table change that took it is done.
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	private static function release_schema_lock() {

		--self::$schema_lock_depth;

		if ( 0 < self::$schema_lock_depth || ! self::$schema_lock_held ) {
			return;
		}

		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::schema_lock_name() ) );

		self::$schema_lock_held = false;
	}

	/**
	 * The name of the lock that lets one request at a time change this site's Automator tables.
	 *
	 * Named locks are shared by every database on the server, so the name carries this site's
	 * database and table prefix. MySQL allows 64 characters.
	 *
	 * @since 8.0.0
	 *
	 * @return string
	 */
	private static function schema_lock_name() {
		global $wpdb;

		return 'automator_schema_' . md5( DB_NAME . '|' . $wpdb->prefix );
	}

	/**
	 * Drop the closure log tables the 8.0.0 closure retirement orphaned.
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	public static function drop_closure_log_tables() {
		global $wpdb;
		foreach ( array( 'uap_closure_log_meta', 'uap_closure_log' ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema migration.
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $wpdb->prefix . $table ) . '`' );
		}
	}

	/**
	 * Remove duplicate recipe_id rows from uap_recipe_count.
	 *
	 * 7.3.0 adds a UNIQUE KEY on recipe_id. Existing sites may have
	 * duplicate rows from the TOCTOU race in add_recipe_count(). This
	 * keeps the row with the highest `runs` value for each recipe_id
	 * and deletes the rest, so the ALTER TABLE succeeds.
	 *
	 * @since 7.3.0
	 *
	 * @return void
	 */
	public static function deduplicate_recipe_count() {

		global $wpdb;

		$table = $wpdb->prefix . 'uap_recipe_count';

		// Check if table exists first — fresh installs won't have it yet.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
		);

		if ( null === $table_exists ) {
			return;
		}

		// Delete all rows except the one with the highest `runs` per recipe_id.
		// Uses a subquery to find the ID of the row with MAX(runs) — not MAX(ID),
		// which would keep the newest row regardless of its run count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off schema migration on a custom table.
		$wpdb->query(
			'DELETE rc FROM `' . esc_sql( $table ) . '` rc
				INNER JOIN (
					SELECT recipe_id, (
						SELECT ID FROM `' . esc_sql( $table ) . '` rc2
						WHERE rc2.recipe_id = grouped.recipe_id
						ORDER BY rc2.runs DESC, rc2.ID DESC
						LIMIT 1
					) AS keep_id
					FROM (
						SELECT recipe_id
						FROM `' . esc_sql( $table ) . '`
						GROUP BY recipe_id
						HAVING COUNT(*) > 1
					) grouped
				) dup ON rc.recipe_id = dup.recipe_id AND rc.ID != dup.keep_id'
		);
	}

	/**
	 * Upgrade the legacy uap_recipe_count index to UNIQUE in place.
	 *
	 * Pre-7.3 schema shipped `KEY recipe_id` (non-unique); 7.3.0 declares
	 * `UNIQUE KEY recipe_id`. dbDelta never drops indexes, so on upgraded
	 * sites it emits `ADD UNIQUE KEY recipe_id` while the old key still
	 * holds the name — MySQL rejects it with "Duplicate key name
	 * 'recipe_id'" on every DB-version bump, and the unique key never
	 * lands. Without it, insert_recipe_count()'s INSERT IGNORE inserts a
	 * duplicate row per completion and get_recipe_total_runs() reads a
	 * stale one.
	 *
	 * Must run AFTER deduplicate_recipe_count() (the ALTER fails on
	 * duplicate recipe_id values) and BEFORE create_tables() (so dbDelta
	 * sees a matching index and emits no ALTER).
	 *
	 * @since 7.3.1
	 *
	 * @return void
	 */
	public static function upgrade_recipe_count_unique_key() {

		global $wpdb;

		$table = $wpdb->prefix . 'uap_recipe_count';

		// Fresh installs have no table yet — dbDelta creates it with the
		// UNIQUE KEY in one shot.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $table )
		);

		if ( null === $table_exists ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off schema migration; reads live index state.
		$index = $wpdb->get_row( 'SHOW INDEX FROM `' . esc_sql( $table ) . "` WHERE Key_name = 'recipe_id'" );

		// No index of that name — dbDelta can ADD the unique key cleanly.
		if ( null === $index ) {
			return;
		}

		// Already unique — nothing to upgrade.
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Column name returned by SHOW INDEX.
		if ( 0 === (int) $index->Non_unique ) {
			return;
		}

		// One statement so the name is never left dangling between queries.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Schema migration.
		$wpdb->query( 'ALTER TABLE `' . esc_sql( $table ) . '` DROP INDEX `recipe_id`, ADD UNIQUE KEY `recipe_id` (`recipe_id`)' );
	}

	/**
	 * Create tables
	 *
	 * Runs under the schema lock, so a request that creates the tables while another one is
	 * creating them waits, and then finds them in place. A request still waiting after
	 * SCHEMA_LOCK_WAIT seconds creates nothing.
	 *
	 * @since 3.0
	 */
	public static function create_tables() {

		if ( ! self::acquire_schema_lock() ) {
			return;
		}

		try {
			$sql = self::get_schema();

			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
			automator_update_option( 'uap_database_version', AUTOMATOR_DATABASE_VERSION );
		} finally {
			self::release_schema_lock();
		}
	}

	/**
	 * Added this to fix MySQL 8 AUTO_INCREMENT issue
	 * with already created tables
	 *
	 * @since  2.9
	 * @author Saad S.
	 */
	public function mysql_8_auto_increment_fix() {
		global $wpdb;

		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_recipe_log`;" );
		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_action_log`;" );
		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_action_log_meta`;" );
		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_trigger_log`;" );
		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_trigger_log_meta`;" );
		$wpdb->query( "ANALYZE TABLE `{$wpdb->prefix}uap_api_log`;" );
	}

	/**
	 * Call views instead of complex queries on log pages
	 *
	 * @version 2.5.1
	 * @author  Saad
	 */
	public function automator_generate_views() {

		do_action( 'automator_database_views_before' );

		if ( AUTOMATOR_DATABASE_VIEWS_VERSION !== automator_get_option( 'uap_database_views_version', 0 ) ) {
			self::create_views();
		}

		do_action( 'automator_activation_views_after' );
	}

	/**
	 * Generate VIEWS
	 *
	 * @since 3.0
	 */
	public static function create_views() {

		// Return empty if VIEWS are disabled
		if ( ! AUTOMATOR_DATABASE_VIEWS_ENABLED ) {
			return;
		}

		global $wpdb;

		$recipe_view       = "{$wpdb->prefix}uap_recipe_logs_view";
		$recipe_view_query = self::recipe_log_view_query();
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema migration; the view body is built from Automator's own table names, with no user input.
		$wpdb->query( "CREATE OR REPLACE SQL SECURITY INVOKER VIEW $recipe_view AS $recipe_view_query" );

		$trigger_view       = "{$wpdb->prefix}uap_trigger_logs_view";
		$trigger_view_query = self::trigger_log_view_query();

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema migration; the view body is built from Automator's own table names, with no user input.
		$wpdb->query( "CREATE OR REPLACE SQL SECURITY INVOKER VIEW $trigger_view AS $trigger_view_query" );

		$action_view       = "{$wpdb->prefix}uap_action_logs_view";
		$action_view_query = self::action_log_view_query();

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema migration; the view body is built from Automator's own table names, with no user input.
		$wpdb->query( "CREATE OR REPLACE SQL SECURITY INVOKER VIEW $action_view AS $action_view_query" );

		$api_view       = "{$wpdb->prefix}uap_api_logs_view";
		$api_view_query = self::api_log_view_query();

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Schema migration; the view body is built from Automator's own table names, with no user input.
		$wpdb->query( "CREATE OR REPLACE SQL SECURITY INVOKER VIEW $api_view AS $api_view_query" );
		automator_update_option( 'uap_database_views_version', AUTOMATOR_DATABASE_VIEWS_VERSION );
	}

	/**
	 * Get the query for recipe log view.
	 *
	 * @since 6.2 - Added log_number.
	 *
	 * @return string Filtered SQL query for the recipe log view.
	 */
	public static function recipe_log_view_query() {

		global $wpdb;

		// Base query to fetch recipe log data.
		$query = "SELECT 
					r.ID AS recipe_log_id,
					r.user_id,
					r.date_time AS recipe_date_time,
					r.completed AS recipe_completed,
					r.run_number,
					r.log_number,
					r.completed,
					r.automator_recipe_id,
					u.user_email,
					u.display_name,
					p.post_title AS recipe_title
				FROM {$wpdb->prefix}uap_recipe_log r
				LEFT JOIN {$wpdb->users} u
					ON u.ID = r.user_id
				JOIN {$wpdb->posts} p
					ON p.ID = r.automator_recipe_id";

		/**
		 * Filter the recipe log view query.
		 *
		 * @param string $query SQL query string.
		 */
		return apply_filters( 'automator_recipe_log_view_query', $query );
	}

	/**
	 * @return string
	 */
	public static function trigger_log_view_query() {
		global $wpdb;

		return apply_filters(
			'automator_trigger_log_view_query',
			"SELECT u.ID AS user_id, u.user_email,
				u.display_name,
				t.automator_trigger_id,
				t.date_time AS trigger_date,
				t.completed AS trigger_completed,
				t.automator_recipe_id,
				t.ID,
				pt.post_title AS trigger_title,
				tm.meta_value AS trigger_sentence,
				tm.run_number AS trigger_run_number,
				tm.run_time AS trigger_run_time,
				pm.meta_value AS trigger_total_times,
				p.post_title AS recipe_title,
				t.automator_recipe_log_id AS recipe_log_id,
				r.date_time AS recipe_date_time,
				r.completed AS recipe_completed,
				r.run_number AS recipe_run_number
			FROM {$wpdb->prefix}uap_trigger_log t
			LEFT JOIN {$wpdb->users} u
			ON u.ID = t.user_id
			LEFT JOIN {$wpdb->posts} p
			ON p.ID = t.automator_recipe_id
			LEFT JOIN {$wpdb->posts} pt
			ON pt.ID = t.automator_trigger_id
			LEFT JOIN {$wpdb->prefix}uap_trigger_log_meta tm
			ON tm.automator_trigger_log_id = t.ID AND tm.meta_key = 'sentence_human_readable'
			LEFT JOIN {$wpdb->prefix}uap_recipe_log r
			ON t.automator_recipe_log_id = r.ID
			LEFT JOIN {$wpdb->postmeta} pm
			ON pm.post_id = t.automator_trigger_id AND pm.meta_key = 'NUMTIMES'"
		);
	}

	/**
	 * @param $group_by
	 *
	 * @return string
	 */
	public static function action_log_view_query( $group_by = true ) {
		global $wpdb;
		$qry = "SELECT a.automator_action_id,
					a.date_time AS action_date,
					a.completed AS action_completed,
					a.error_message,
					a.automator_recipe_id,
					a.ID AS action_log_id,
					a.automator_recipe_log_id AS recipe_log_id,
					r.date_time AS recipe_date_time,
					r.completed AS recipe_completed,
					r.run_number AS recipe_run_number,
					pa.post_title AS action_title,
					am.meta_value AS action_sentence,
					p.post_title AS recipe_title,
					u.ID AS user_id,
					u.user_email,
					u.display_name
			FROM {$wpdb->prefix}uap_action_log a
			LEFT JOIN {$wpdb->prefix}uap_recipe_log r
			ON a.automator_recipe_log_id = r.ID
			LEFT JOIN {$wpdb->posts} p
			ON p.ID = a.automator_recipe_id
			JOIN {$wpdb->posts} pa
			ON pa.ID = a.automator_action_id
			LEFT JOIN {$wpdb->prefix}uap_action_log_meta am
			ON a.automator_action_id = am.automator_action_id AND am.automator_action_log_id = a.ID AND am.user_id = a.user_id AND am.meta_key = 'sentence_human_readable_html'
			LEFT JOIN {$wpdb->users} u
			ON a.user_id = u.ID";
		if ( $group_by ) {
			$qry .= ' GROUP BY a.ID';
		}

		return apply_filters(
			'automator_action_log_view_query',
			$qry
		);
	}

	/**
	 * @param $group_by
	 *
	 * @return string
	 */
	public static function api_log_view_query() {

		global $wpdb;
		$qry = "SELECT
				api.ID,
				api.date_time AS date,
				u.user_email,
				u.display_name,
				u.ID AS user_id,
				pr.post_title AS recipe_title,
				rl.automator_recipe_id,
				al.automator_recipe_log_id AS recipe_log_id,
				rl.date_time AS recipe_date_time,
				rl.completed AS recipe_completed,
				rl.run_number AS recipe_run_number,
				pa.post_title AS title,
				asen.meta_value AS sentence,
				al.automator_action_id as item_id,
				al.completed AS completed,
				al.error_message as error_message,
				api.type,
				api.item_log_id,
				api.status,
				api.params,
				api.price,
				api.balance,
				api.notes,
				api.time_spent,
				api.endpoint
				FROM {$wpdb->prefix}uap_api_log api
				LEFT JOIN {$wpdb->prefix}uap_action_log al
				ON al.ID = api.item_log_id
				LEFT JOIN {$wpdb->prefix}uap_recipe_log rl
				ON al.automator_recipe_log_id = rl.ID
				LEFT JOIN {$wpdb->posts} pr
				ON pr.ID = al.automator_recipe_id
				JOIN {$wpdb->posts} pa
				ON pa.ID = al.automator_action_id
				LEFT JOIN {$wpdb->prefix}uap_action_log_meta asen
				ON asen.automator_action_log_id = al.ID AND asen.meta_key = 'sentence_human_readable_html'
				LEFT JOIN {$wpdb->users} u
				ON al.user_id = u.ID
				WHERE api.type = 'action'
				UNION SELECT
				api.ID,
				api.date_time AS date,
				u.user_email,
				u.display_name,
				u.ID AS user_id,
				pr.post_title AS recipe_title,
				rl.automator_recipe_id,
				tl.automator_recipe_log_id as recipe_log_id,
				rl.date_time AS recipe_date_time,
				rl.completed AS recipe_completed,
				rl.run_number AS recipe_run_number,
				pt.post_title AS title,
				tsen.meta_value AS sentence,
				tl.automator_trigger_id as item_id,
				tl.completed AS completed,
				'' as error_message,
				api.type,
				api.item_log_id,
				api.status,
				api.params,
				api.price,
				api.balance,
				api.notes,
				api.time_spent,
				api.endpoint
				FROM {$wpdb->prefix}uap_api_log api
				LEFT JOIN {$wpdb->prefix}uap_trigger_log tl
				ON tl.ID = api.item_log_id
				LEFT JOIN {$wpdb->prefix}uap_recipe_log rl
				ON tl.automator_recipe_log_id = rl.ID
				LEFT JOIN {$wpdb->posts} pr
				ON pr.ID = tl.automator_recipe_id
				JOIN {$wpdb->posts} pt
				ON pt.ID = tl.automator_trigger_id
				LEFT JOIN {$wpdb->prefix}uap_trigger_log_meta tsen
				ON tsen.automator_trigger_log_id = tl.ID AND tsen.meta_key = 'sentence_human_readable'
				LEFT JOIN {$wpdb->users} u
				ON tl.user_id = u.ID
				WHERE api.type = 'trigger'";

		return apply_filters(
			'automator_api_log_view_query',
			$qry
		);
	}

	/**
	 * Check if specific VIEW is missing.
	 *
	 * @param $type
	 *
	 * @return bool
	 */
	public static function is_view_exists( $type = 'recipe' ) {

		if ( ! AUTOMATOR_DATABASE_VIEWS_ENABLED ) {
			return false;
		}

		global $wpdb;
		$recipe_view = '';
		if ( 'recipe' === $type ) {
			$recipe_view = "{$wpdb->prefix}uap_recipe_logs_view";
		}
		if ( 'trigger' === $type ) {
			$recipe_view = "{$wpdb->prefix}uap_trigger_logs_view";
		}
		if ( 'action' === $type ) {
			$recipe_view = "{$wpdb->prefix}uap_action_logs_view";
		}
		if ( 'api' === $type ) {
			$recipe_view = "{$wpdb->prefix}uap_api_logs_view";
		}

		if ( empty( $recipe_view ) ) {
			return false;
		}
		$results = self::all_views( true );
		if ( ! in_array( $recipe_view, $results, true ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Check if all Automator VIEWS exists. Return empty if all VIEWS exists else only the ones that are missing.
	 *
	 * @param $return_missing
	 *
	 * @return array
	 * @version 3.0
	 */
	public static function all_views( $return_missing = false ) {

		// Return empty if VIEWS are disabled
		if ( ! AUTOMATOR_DATABASE_VIEWS_ENABLED ) {
			return array();
		}

		global $wpdb;
		$db      = DB_NAME;
		$results = $wpdb->get_results( "SHOW FULL TABLES IN `$db` WHERE TABLE_TYPE LIKE '%VIEW%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$return  = array(
			"{$wpdb->prefix}uap_recipe_logs_view",
			"{$wpdb->prefix}uap_trigger_logs_view",
			"{$wpdb->prefix}uap_action_logs_view",
			"{$wpdb->prefix}uap_api_logs_view",
		);

		if ( ! $results ) {
			return $return_missing ? $return : array();
		}
		foreach ( $results as $r ) {
			if ( ! is_object( $r ) ) {
				continue;
			}
			foreach ( $r as $rr ) {
				$return = array_diff( $return, array( $rr ) );
			}
		}

		return $return;
	}

	/**
	 * Returns the list of Automator views.
	 *
	 * @return array The list of Automator views.
	 */
	public static function get_views() {

		global $wpdb;

		return array(
			'uap_recipe_logs_view'  => $wpdb->prefix . 'uap_recipe_logs_view',
			'uap_trigger_logs_view' => $wpdb->prefix . 'uap_trigger_logs_view',
			'uap_action_logs_view'  => $wpdb->prefix . 'uap_action_logs_view',
			'uap_api_logs_view'     => $wpdb->prefix . 'uap_api_logs_view',
		);
	}

	/**
	 * Purges a specific table.
	 *
	 * @param string $table_name
	 *
	 * @return bool|int|\mysqli_result|null
	 */
	public static function empty_table( $table_name = '' ) {

		global $wpdb;

		$prefixed_tb_name = $wpdb->prefix . $table_name;

		return $wpdb->query( 'TRUNCATE `' . esc_sql( $prefixed_tb_name ) . '`' );
	}

	/**
	 * Drops the selected view.
	 *
	 * @param string $view_name The name of the view.
	 *
	 * @return boolean True if view was dropped. Otherwise, false.
	 */
	public static function drop_view( $view_name = '' ) {

		global $wpdb;

		$dropped = false;

		$views = self::get_views();

		// Only allow dropping of view owned by Automator.
		if ( in_array( $view_name, array_keys( $views ), true ) ) {

			$dropped = $wpdb->query( 'DROP VIEW IF EXISTS `' . esc_sql( $views[ $view_name ] ) . '`' );

		}

		return $dropped;
	}

	/**
	 * Empties the log tables and the links from app events to the runs they started, then fires automator_tables_purged.
	 *
	 * @return true
	 */
	public static function purge_tables() {

		global $wpdb;

		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_recipe_log`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_recipe_log_meta`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_action_log`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_action_log_meta`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_trigger_log`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_trigger_log_meta`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_api_log`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_api_log_response`;" );
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_tokens_log`;" );
		// The app events stay; their links name runs by an id that now starts over.
		$wpdb->query( "TRUNCATE TABLE `{$wpdb->prefix}uap_platform_inbox_runs`;" );

		do_action( 'automator_tables_purged' );

		return true;
	}

	/**
	 * @return void
	 */
	public static function fix_automator_db_tables() {
		$missing_views = self::all_views( true );

		// If nothing is missing, bail
		if ( empty( $missing_views ) ) {
			return;
		}

		self::verify_base_tables( true );
	}

	/**
	 * Schedule a one time event to update the uap_options table with wp_options data
	 * @return void
	 */
	public static function async_wp_options_migration() {
		if ( '' !== get_option( 'uncanny_automator_v6_options_migrated', '' ) ) {
			return;
		}
		wp_schedule_single_event( time() + 8, 'uap_options_migration' );
	}

	/**
	 * Fetch all the uap_options that have empty values and update them with wp_options data
	 * @return void
	 */
	public static function uap_options_migration_func() {
		global $wpdb;

		$like_patterns = array(
			'automator_%',
			'uncanny_automator_%',
			'uap_%',
			'_uoa_%',
			'_uncanny_automator%',
			'_uncanny_credits%',
			'UO_REDIRECTURL_%',
			'_uncannyowl_zoom_%',
			'uoa_setup_wiz_has_connected',
			'zoho_campaigns_%',
			'USERROLEADDED_migrated',
			'_uncannyowl_slack_settings',
			'affwp_insert_referral_migrated',
			'ua_facebook%',
			'_uncannyowl_gtt%',
		);

		// Generate LIKE conditions dynamically
		$like_conditions = array_map(
			function ( $pattern ) use ( $wpdb ) {
				return $wpdb->prepare( 'option_name LIKE %s', $pattern );
			},
			$like_patterns
		);

		// Combine all conditions with OR
		$conditions_query = implode( ' OR ', $like_conditions );

		// SQL query for UPSERT (Insert or Update if option_name exists)
		$sql_query = "INSERT INTO {$wpdb->prefix}uap_options (option_name, option_value, autoload)
SELECT option_name, option_value, autoload
FROM {$wpdb->prefix}options
WHERE $conditions_query
ON DUPLICATE KEY UPDATE
	option_value = VALUES(option_value),
	                   autoload = VALUES(autoload)";

		// Execute the query
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Each LIKE condition is prepared above; the rest is Automator's and WordPress's own table names.
		$wpdb->query( $sql_query );

		foreach ( self::get_automator_async_run_with_hash() as $async_action ) {
			self::copy_async_payload( $async_action['hash'] );
		}

		add_option( 'uncanny_automator_v6_options_migrated', time() );
	}

	/**
	 * Copy one pending async job's payload from wp_options into uap_options, once.
	 *
	 * A payload already in uap_options (moved by the copy above, as Pro's automator_async_* payloads
	 * are, or by an earlier run) is left as it is. A job without a payload has nothing to copy.
	 *
	 * @since 8.0.0
	 *
	 * @param mixed $hash The payload's option name, the job's first argument.
	 *
	 * @return void
	 */
	private static function copy_async_payload( $hash ) {
		global $wpdb;

		if ( ! is_string( $hash ) || '' === $hash ) {
			return;
		}

		$copied = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->prefix}uap_options WHERE option_name = %s", $hash ) );

		if ( null !== $copied ) {
			return;
		}

		$payload = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $hash ) );

		if ( null === $payload ) {
			return;
		}

		$wpdb->insert(
			$wpdb->prefix . 'uap_options',
			array(
				'option_name'  => $hash,
				'option_value' => $payload->option_value,
				'autoload'     => $payload->autoload,
			),
			array(
				'%s',
				'%s',
				'%s',
			)
		);
	}

	/**
	 * @return array
	 */
	public static function get_automator_async_run_with_hash() {
		$query_args = array(
			'hook'     => 'automator_async_run_with_hash',
			'status'   => Services\Action_Scheduler::STATUS_PENDING,
			'per_page' => -1,
		);

		$results = array();

		foreach ( Services\Action_Scheduler::get_scheduled_actions( $query_args ) as $action ) {
			$args = $action->get_args();

			$results[] = array(
				'hash' => ! empty( $args ) ? $args[0] : null,
			);
		}

		return $results;
	}
}
