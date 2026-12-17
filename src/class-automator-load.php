<?php
/**
 * Automator_Load
 *
 * Boot loads Automator plugin.
 *
 * @class   Automator_Load
 * @since   3.0
 * @version 3.0
 * @author  Saad S.
 * @package Uncanny_Automator
 */

namespace Uncanny_Automator;

use Uncanny_Automator\App\Infrastructure\Database\Database;
use Uncanny_Automator\App\Infrastructure\Exceptions\Store_Exception;
use Uncanny_Automator\App\Transports\Model_Context_Protocol\OAuth\Token_Cleanup;
use Uncanny_Automator\Services\CLI\Logs\Prune_Command;

use function Uncanny_Automator\App\Infrastructure\automator_license_manager;

/**
 * Class Automator_Load
 *
 * @package Uncanny_Automator
 */
class Automator_Load {

	/**
	 * The instance of the class
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      Object
	 */
	public static $instance = null;

	/**
	 * @var array
	 */
	public static $core_class_inits = array();

	/**
	 * @var array
	 */
	public static $integrations = array();

	/**
	 * @var array
	 */
	public static $active_integrations = array();

	/**
	 * @var bool
	 */
	public static $any_recipes_active = false;
	/**
	 * @var bool
	 */
	public static $is_admin_sect = false;

	/**
	 * class constructor
	 */
	public function __construct() {

		add_action( 'upgrader_process_complete', array( $this, 'flag_last_updated' ), 20, 2 );

		// Load text domain
		add_action(
			'init',
			function () {
				Automator()->automator_load_textdomain();
			}
		);

		if ( isset( $_SERVER['REQUEST_URI'] ) && strpos( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), 'favicon' ) ) {
			// bail out if it's favicon.ico
			return;
		}

		self::$is_admin_sect = is_admin();

		// Check if any recipes are active (kept for analytics/backwards compatibility)
		self::$any_recipes_active = $this->any_active_recipe();

		// Load both admin & non-admin files.
		add_filter( 'automator_core_files', array( $this, 'global_classes' ) );

		// Load Admin only files.
		add_filter( 'automator_core_files', array( $this, 'admin_only_classes' ) );

		// Load Custom Post Types only files.
		add_filter( 'automator_core_files', array( $this, 'custom_post_types_classes' ) );

		// Load Gutenberg Block files.
		add_filter( 'automator_core_files', array( $this, 'gutenberg_block_classes' ) );

		// Add the pro links utm_r attributes.
		add_action( 'admin_footer', array( $this, 'global_utm_r_links' ) );

		add_action( 'activated_plugin', array( $this, 'automator_activated' ) );

		// Show 'Upgrade to Pro' on plugins page.
		add_filter(
			'plugin_action_links_' . plugin_basename( AUTOMATOR_BASE_FILE ),
			array(
				$this,
				'uo_automator_upgrade_to_pro_link',
			),
			99
		);

		add_action( 'admin_init', array( $this, 'automator_schedule_healthchecks' ) );

		add_action( 'admin_init', array( $this, 'maybe_cleanup_legacy_crons' ) );

		add_action( 'admin_init', array( $this, 'maybe_cleanup_hook_migration_tombstones' ) );

		add_action( 'admin_notices', array( $this, 'check_runtime_environment' ) );

		// Register recipe manifest hooks for demand-driven integration loading.
		Recipe_Manifest::get_instance()->register_hooks();

		$this->load_automator();

		// Show set-up wizard.
		$this->initiate_setup_wizard();

		// Mount the walkthrough host on every Automator admin screen.
		$this->initiate_walkthroughs();

		// Show upgrade notice from readme.txt.
		if ( self::$is_admin_sect ) {
			add_action(
				'in_plugin_update_message-' . plugin_basename( AUTOMATOR_BASE_FILE ),
				array( $this, 'in_plugin_update_message' ),
				10,
				2
			);
			$this->load_deactivation_survey();
		}

		// Load logs auto prune.
		$this->load_logs_autoremoval();

		// Load restore trigger status.
		$this->load_logs_multiple_trigger_status_restore();

		// Loads all cli commands.
		$this->load_cli_commands();

		// Load AI settings.
		$this->load_ai_settings_admin_post_hooks();

		// Load admin post routes.
		$this->load_admin_post_routes();

		// Auto-delete user logs.
		add_action( 'deleted_user', array( $this, 'auto_prune_user_logs_handler' ), 10, 3 );

		// A user removed from a site, without being deleted, leaves no run snapshots there.
		add_action( 'remove_user_from_blog', array( $this, 'purge_removed_user_run_snapshots' ), 10, 1 );

		// A user deleted from the network may have run recipes on any of its sites.
		add_action( 'wpmu_delete_user', array( $this, 'purge_network_user_records' ), 10, 1 );
	}

	/**
	 * Loads the admin post routes.
	 *
	 * @return void
	 */
	public function load_admin_post_routes() {
		// To BugBot: We have an autoloader, so stop marking as a bug because we dont put require_once or include here.
		Services\Admin_Post\Routes_Registry::register();
	}

	/**
	 * Loads the AI settings admin post hooks.
	 *
	 * @return void
	 */
	public function load_ai_settings_admin_post_hooks() {
		Core\Lib\AI\Adapters\Integration\AI_Settings::register_wp_hooks();
	}

	/**
	 * Loads all WP-CLI Commands.
	 *
	 * @return void
	 */
	public function load_cli_commands() {

		// Only loads in WP_CLI.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$dependecy      = new Prune_Logs( false );
			$prune_commands = new Prune_Command( $dependecy );
			$prune_commands->register_command();
		}
	}

	/**
	 * Flags the last automator pro update time.
	 *
	 * @return void
	 * @var string[] $options
	 *
	 * @var object $upgrader_object
	 */
	public function flag_last_updated( $upgrader_object, $options ) {
		// Bail if the options are not set.
		if ( ! isset( $options['action'] ) || ! isset( $options['type'] ) ) {
			return;
		}

		// Check if it's a plugin update.
		if ( 'update' !== $options['action'] || 'plugin' !== $options['type'] ) {
			return;
		}

		// The plugins being updated are stored in the 'plugins' key of the options array.
		if ( ! isset( $options['plugins'] ) || ! is_array( $options['plugins'] ) ) {
			return;
		}

		// The path to the specific plugin to check for, relative to the wp-content/plugins directory.
		$specific_plugin_path = plugin_basename( AUTOMATOR_BASE_FILE );

		foreach ( $options['plugins'] as $plugin_path ) {
			if ( $plugin_path !== $specific_plugin_path ) {
				continue;
			}
			// Update an option with the current time for the specific plugin.
			automator_update_option( 'automator_last_updated', current_time( 'mysql' ) );
			break; // No need to continue the loop.
		}
	}

	/**
	 * Checks runtime environment.
	 *
	 * - Displays some message on web assembly.
	 *
	 * @return void
	 */
	public function check_runtime_environment() {

		if ( is_array( $_SERVER ) && isset( $_SERVER['SERVER_SOFTWARE'] ) && 'php.wasm' === strtolower( trim( $_SERVER['SERVER_SOFTWARE'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash

			echo '<div class="notice notice-error"><p>'
				. esc_html_x( 'Uncanny Automator cannot currently run in WP Playground environments because Playground cannot support custom tables, cURL or SSL PHP functions. Please consider trying the free Uncanny Automator plugin in your own environment instead.', 'Uncanny Automator', 'uncanny-automator' ) // phpcs:ignore WordPress.WhiteSpace.PrecisionAlignment.Found
				. '</p></div>'; // phpcs:ignore WordPress.WhiteSpace.PrecisionAlignment.Found
		}
	}

	/**
	 * @return void
	 */
	public function load_deactivation_survey() {

		add_action(
			'admin_menu',
			function () {
				// See Usage instructions below for more information.
				define(
					'AUTOMATOR_DEACTIVATION_SURVEY_URL',
					'https://survey.automatorplugin.com/wp-json/am-deactivate-survey/v1/deactivation-data/'
				);
				new \Automator_Deactivation_Survey(
					'Uncanny Automator',
					'uncanny-automator'
				);
			},
			100
		);
	}

	/**
	 * Loads logs auto removal class to register the hooks.
	 *
	 * @return void
	 */
	public function load_logs_autoremoval() {
		( new \Uncanny_Automator\Services\Logger_Auto_Removal() )->register_hooks();
	}

	/**
	 * Lods log multiple trigger status retoration.
	 *
	 * @return void
	 */
	public function load_logs_multiple_trigger_status_restore() {
		( new \Uncanny_Automator\Services\Multiple_Triggers_Restore_Failed_Logs() )->restore_once();
	}

	/**
	 * @param $plugin
	 */
	public function automator_activated( $plugin ) {

		// If it's not Automator, bail
		if ( plugin_basename( AUTOMATOR_BASE_FILE ) !== $plugin ) {
			return;
		}

		// If disbaled by filter
		if ( false === apply_filters( 'automator_on_activate_redirect_to_dashboard', true ) ) {
			return;
		}

		// Check if the current user can activate plugin
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		// If activated via AJAX or REST
		if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// If activated via CRON
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			return;
		}

		// If not defined cli
		if ( function_exists( 'php_sapi_name' ) && php_sapi_name() === 'cli' ) {
			return;
		}

		// Bail if from Codeception WPTestCase.
		if ( class_exists( '\Codeception\TestCase\WPTestCase' ) ) {
			return;
		}

		// Bail if in WP CLI mode.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}

		// If HTTP_USER_AGENT is missing for an automated script
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return;
		}

		$checked = filter_input( INPUT_POST, 'checked', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );

		// Bail if bulked activated and there are more than 1 plugin.
		if ( is_array( $checked ) && count( $checked ) >= 2 ) {
			return;
		}

		// Bail if not from `wp-admin/plugins.php` (e.g coming from an ajax, or unit test)
		if ( ! check_admin_referer( 'activate-plugin_' . $plugin ) ) {
			return;
		}

		// If the site is not previously connected, let's redirect to Setup Wizard
		if ( class_exists( '\Uncanny_Automator\Api_Server' ) && empty( automator_license_manager()->get_key() ) ) {
			wp_redirect( esc_url_raw( admin_url( 'admin.php?page=uncanny-automator-setup-wizard' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit();
		}

		// Else, redirect back to Dashboard
		wp_redirect( esc_url_raw( admin_url( 'admin.php?page=uncanny-automator-dashboard' ) ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit();
	}

	/**
	 * Callback function to `plugin_action_links_{$path}` to add our 'Upgrade to Pro' link.
	 *
	 * @param array $links The accepted argument.
	 *
	 * @return array The links.
	 */
	public function uo_automator_upgrade_to_pro_link( $links ) {

		// Check if Automator Pro is not active.
		if ( ! defined( 'AUTOMATOR_PRO_FILE' ) ) {

			$link = 'https://automatorplugin.com/pricing/?utm_source=uncanny-automator&utm_medium=in-plugin&utm_content=plugins-page&utm_campaign=upgrade-to-pro';

			$settings_link = sprintf( '<a href="%s" target="_blank" style="color: rgb(0, 163, 42); font-weight: 700;">%s</a>', $link, esc_html__( 'Upgrade to Pro', 'uncanny-automator' ) );

			array_unshift( $links, $settings_link );

		}

		return $links;
	}

	/**
	 *
	 */
	public function load_automator() {
		// If it's not required to load automator, bail
		if ( false === LOAD_AUTOMATOR ) {
			return;
		}

		do_action( 'automator_before_configure' );

		// Load Utilities
		$this->initialize_utilities();

		// Load Configuration
		$this->initialize_automator_db();

		// Load the core files
		$this->initialize_core_automator();

		// Load the services.
		$this->load_services();

		// Load system overwrites.
		$this->load_overwrites();

		do_action( 'automator_configuration_complete' );

		add_action( 'wpforms_loaded', array( $this, 'wpforms_integration' ) );
	}

	/**
	 * Load constant overwrites or early filters.
	 *
	 * Adds filters for enabling debug mode and determining whether Automator should load.
	 *
	 * @return void
	 */
	public function load_overwrites() {
		add_filter( 'automator_should_enable_debug_mode', array( $this, 'should_enable_debug_mode_handler' ) );
		add_filter( 'automator_should_load_automator', array( $this, 'should_load_automator' ) );
	}

	/**
	 * Check if debug mode should be enabled.
	 *
	 * @return bool True if debug mode is enabled, false otherwise.
	 */
	public function should_enable_debug_mode_handler() {
		return ! empty( automator_get_option( 'automator_settings_debug_notices_enabled', false ) );
	}

	/**
	 * Check if Automator should load.
	 *
	 * @return bool True if Automator should load, false otherwise.
	 */
	public function should_load_automator() {
		return filter_var( automator_get_option( 'load_automator', true ), FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Loads the RESTful API services.
	 *
	 * @since 4.15
	 */
	public function load_services() {

		// Rest services.
		add_action(
			'rest_api_init',
			function ( \WP_REST_Server $wp_rest_server ) {
				// Register our routes when 'rest_api_init' is called.
				// Only require the route when needed.
				require_once UA_ABSPATH . 'src/core/services/rest-routes.php';
				Rest\Log_Endpoint\rest_api_init( $wp_rest_server );
			},
			10,
			1
		);

		$this->register_fields_logger();

		require_once UA_ABSPATH . 'src/core/services/logger/async-logger.php';

		// App integration REST and Admin Post action manager.
		( new \Uncanny_Automator\Services\App_Integrations\Action_Manager() )->register_hooks();
	}

	/**
	 * Registers the fields logger.
	 *
	 * @return void
	 */
	public function register_fields_logger() {

		require_once UA_ABSPATH . 'src/core/services/logger.php';

		\Uncanny_Automator\Logger\fields_logger_register_listeners();
	}

	/**
	 *
	 */
	public function wpforms_integration() {
		if ( ! class_exists( 'WPForms' ) ) {
			return;
		}

		if ( version_compare( WPFORMS_VERSION, '1.7.0', '<' ) ) {
			return;
		}

		add_filter(
			'wpforms_load_providers',
			function ( $providers ) {
				$providers[] = 'uncanny-automator';

				return $providers;
			},
			99,
			1
		);

		add_action(
			'wpforms_load_uncanny-automator_provider',
			function () {
				require_once UA_ABSPATH . 'src/core/admin/class-wpforms-provider.php';
			},
			99
		);
	}

	/**
	 * Initialize static singleton class that has shared functions and variables
	 *
	 * @since 1.0.0
	 */
	public function initialize_utilities() {

		Utilities::get_instance();
	}

	/**
	 * Initialize static singleton class that configures all constants, utilities variables and handles
	 * activation/deactivation
	 *
	 * @since 1.0.0
	 */
	public function initialize_automator_db() {

		$config_instance = Automator_DB::get_instance();

		register_activation_hook(
			AUTOMATOR_BASE_FILE,
			array(
				$this,
				'plugin_activated',
			)
		);

		$db_version = automator_get_option( 'uap_database_version', null );

		// Read before the activation below records a version: a site with no
		// database version yet is being installed, not upgraded.
		self::$is_fresh_install = ( null === $db_version );

		// Remember which version the site started on. Features that treat
		// new and upgraded sites differently read this; sites that
		// upgraded from before it existed have no value.
		if ( self::$is_fresh_install && null === automator_get_option( self::OPTION_INSTALLED_VERSION, null ) ) {
			automator_update_option( self::OPTION_INSTALLED_VERSION, AUTOMATOR_PLUGIN_VERSION );
		}

		if ( null === $db_version || (string) AUTOMATOR_DATABASE_VERSION !== (string) $db_version ) {
			// After an update several requests find the old version at once. One changes the
			// tables and the others wait for it. Only that one refreshes the tables' counters:
			// the statements read every log table, and there is nothing new to read for a
			// request that changed none of them.
			if ( Automator_DB::activation() ) {
				$config_instance->mysql_8_auto_increment_fix();
			}
		}

		if ( (string) AUTOMATOR_DATABASE_VIEWS_VERSION !== (string) automator_get_option( 'uap_database_views_version', 0 ) ) {
			$config_instance->automator_generate_views();
		}
	}

	/**
	 * Option holding the plugin version the site was first installed on.
	 *
	 * @var string
	 */
	const OPTION_INSTALLED_VERSION = 'automator_installed_version';

	/**
	 * Whether this request is the plugin's first load on a site with no
	 * Automator database version yet.
	 *
	 * @var bool|null
	 */
	private static $is_fresh_install = null;

	/**
	 * Whether this request installs the plugin on a site for the first time.
	 *
	 * False until initialize_automator_db() has read the database version, so
	 * callers that run earlier treat the site as an existing install.
	 *
	 * @since 8.0.0
	 *
	 * @return bool
	 */
	public static function is_fresh_install() {
		return true === self::$is_fresh_install;
	}

	/**
	 * Fires when the plugin is activated
	 *
	 * @return void
	 */
	public function plugin_activated() {

		// Clean up legacy cron hooks (v7.0+).
		// These crons were replaced by the new Trigger Engine using wp_after_insert_post.
		self::cleanup_legacy_cron_hooks();

		Automator_DB::activation();

		( new Token_Cleanup() )->schedule_cleanup();
	}

	/**
	 *
	 */
	public function initialize_core_automator() {
		do_action( 'automator_before_init' );

		$classes = apply_filters( 'automator_core_files', array() );

		if ( empty( $classes ) ) {
			return;
		}

		// only load if it's admin
		$this->load_traits();

		foreach ( $classes as $class_name => $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}
			require_once $file;
			$class                                 = __NAMESPACE__ . '\\' . $class_name;
			self::$core_class_inits[ $class_name ] = new $class();
		}

		do_action( 'automator_after_init' );
	}

	/**
	 * Creates singleton instance of class
	 *
	 * @return Automator_Load $instance The Automator_Load Class
	 * @since 1.0.0
	 */
	public static function get_instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * @param $args
	 * @param $response
	 */
	public function in_plugin_update_message( $args, $response ) {
		$upgrade_notice = '';
		if ( isset( $response->upgrade_notice ) && ! empty( $response->upgrade_notice ) ) {
			$upgrade_notice .= '<div class="ua_plugin_upgrade_notice">';
			$upgrade_notice .= sprintf( '<strong>%s</strong>', esc_html__( 'Heads up!', 'uncanny-automator' ) );
			$upgrade_notice .= preg_replace( '~\[([^\]]*)\]\(([^\)]*)\)~', '<a href="${2}">${1}</a>', $response->upgrade_notice );
			$upgrade_notice .= '</div>';
		}

		echo wp_kses_post(
			apply_filters(
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public hook name, kept for compatibility.
				'uap_in_plugin_update_message',
				$upgrade_notice ? '</p>' . wp_kses_post( $upgrade_notice ) . '<p class="dummy">' : '',
				$args
			)
		);
	}

	/**
	 * @param array $classes
	 *
	 * @return array|mixed
	 */
	public function admin_only_classes( $classes = array() ) {
		/**
		 * Admin.
		 */
		if ( ! self::$is_admin_sect && ! Automator()->helpers->recipe->is_automator_ajax() ) {
			return $classes;
		}

		do_action( 'automator_before_admin_init' );

		$classes['Admin_Menu']                     = UA_ABSPATH . 'src/core/admin/class-admin-menu.php';
		$classes['Prune_Logs']                     = UA_ABSPATH . 'src/core/admin/class-prune-logs.php';
		$classes['Admin_Logs']                     = UA_ABSPATH . 'src/core/admin/admin-logs/admin-logs.php';
		$classes['Admin_Tools']                    = UA_ABSPATH . 'src/core/admin/admin-tools/admin-tools.php';
		$classes['Admin_Settings']                 = UA_ABSPATH . 'src/core/admin/admin-settings/admin-settings.php';
		$classes['Pro_Upsell']                     = UA_ABSPATH . 'src/core/admin/pro-upgrade/class-pro-upsell.php';
		$classes['Addons']                         = UA_ABSPATH . 'src/core/admin/addons/class-addons.php';
		$classes['Automator_Review']               = UA_ABSPATH . 'src/core/admin/class-automator-review.php';
		$classes['Automator_Notifications']        = UA_ABSPATH . 'src/core/admin/notifications/notifications.php';
		$classes['Automator_Tooltip_Notification'] = UA_ABSPATH . 'src/core/admin/tooltip-notification/class-tooltip-notification.php';
		$classes['Automator_Tooltip_48hr']         = UA_ABSPATH . 'src/core/admin/tooltip-notification/tooltips/class-connect-ai-reminder.php';
		$classes['Admin_Template_Library']         = UA_ABSPATH . 'src/core/admin/class-admin-template-library.php';
		$classes['Admin_Ai_Settings']              = UA_ABSPATH . 'src/core/admin/class-admin-ai-settings.php';
		$classes['Ai_Connection_State']            = UA_ABSPATH . 'src/core/admin/class-ai-connection-state.php';
		$classes['Admin_Ai_Menu']                  = UA_ABSPATH . 'src/core/admin/class-admin-ai-menu.php';
		$classes['Admin_Menu_Order']               = UA_ABSPATH . 'src/core/admin/class-admin-menu-order.php';
		$classes['Community_Support']              = UA_ABSPATH . 'src/core/admin/class-community-support.php';

		$classes['Api_Log'] = UA_ABSPATH . 'src/core/admin/api-log/class-api-log.php';

		$classes['Add_User_Recipe_Type'] = UA_ABSPATH . 'src/core/classes/class-add-user-recipe-type.php';
		if ( ! defined( 'AUTOMATOR_PRO_FILE' ) ) {
			$classes['Add_Anon_Recipe_Type'] = UA_ABSPATH . 'src/core/anon/class-add-anon-recipe-type.php';
		}
		do_action( 'automator_after_admin_init' );

		/**
		 * Automator Custom Post Types.
		 */
		//$classes = $this->custom_post_types_classes( $classes );

		/**
		 * Activity Stream / Logs.
		 */
		$classes = $this->activity_stream_classes( $classes );

		/**
		 * Classes.
		 */
		do_action( 'automator_before_classes_init' );

		$classes['Populate_From_Query'] = UA_ABSPATH . 'src/core/classes/class-populate-from-query.php';

		do_action( 'automator_after_classes_init' );

		return $classes;
	}

	/**
	 * @param array $classes
	 *
	 * @return array|mixed
	 */
	public function custom_post_types_classes( $classes = array() ) {

		do_action( 'automator_before_automator_post_types_init' );

		$classes['Recipe_Post_Type']         = UA_ABSPATH . 'src/core/automator-post-types/uo-recipe/class-recipe-post-type.php';
		$classes['Recipe_Post_Metabox']      = UA_ABSPATH . 'src/core/automator-post-types/uo-recipe/class-recipe-post-metabox.php';
		$classes['Recipe_Post_Utilities']    = UA_ABSPATH . 'src/core/automator-post-types/uo-recipe/class-recipe-post-utilities.php';
		$classes['Triggers_Post_Type']       = UA_ABSPATH . 'src/core/automator-post-types/uo-trigger/class-triggers-post-type.php';
		$classes['Actions_Post_Type']        = UA_ABSPATH . 'src/core/automator-post-types/uo-action/class-actions-post-type.php';
		$classes['Blocks_Post_Type']         = UA_ABSPATH . 'src/core/automator-post-types/uo-block/class-blocks-post-type.php';
		$classes['Block_Modifier_Post_Type'] = UA_ABSPATH . 'src/core/automator-post-types/uo-block-modifier/class-block-modifier-post-type.php';
		$classes['Automator_Taxonomies']     = UA_ABSPATH . 'src/core/automator-post-types/uo-taxonomies/class-automator-taxonomies.php';

		do_action( 'automator_after_automator_post_types_init' );

		return $classes;
	}

	/**
	 * @param array $classes
	 *
	 * @return array|mixed
	 */
	public function gutenberg_block_classes( $classes = array() ) {

		do_action( 'automator_before_blocks_init' );

		$classes['Blocks'] = UA_ABSPATH . 'src/core/blocks/class-blocks.php';

		do_action( 'automator_after_blocks_init' );

		return $classes;
	}

	/**
	 * @param array $classes
	 *
	 * @return array|mixed
	 */
	public function activity_stream_classes( $classes = array() ) {

		do_action( 'automator_before_activity_stream_init' );

		$classes['Activity_Log'] = UA_ABSPATH . 'src/core/admin/class-activity-log.php';

		do_action( 'automator_after_activity_stream_init' );

		return $classes;
	}


	/**
	 * @param array $classes
	 *
	 * @return array
	 */
	public function global_classes( $classes = array() ) {
		/**
		 * Class autoloader.
		 */
		do_action( 'automator_before_autoloader' );

		// WP admin toolbar entry (admin + frontend for logged-in users).
		$classes['Automator_WP_Admin_Bar'] = UA_ABSPATH . 'src/core/admin/class-automator-wp-admin-bar.php';

		$classes['Automator_Walkthrough_Rest_Api'] = UA_ABSPATH . 'src/core/admin/walkthroughs/class-automator-walkthrough-rest-api.php';
		$classes['Background_Actions']             = UA_ABSPATH . 'src/core/classes/class-background-actions.php';
		$classes['Calculation_Token']              = UA_ABSPATH . 'src/core/classes/class-calculation-token.php';
		$classes['Copy_Recipe_Parts']              = UA_ABSPATH . 'src/core/admin/class-copy-recipe-parts.php';
		$classes['Export_Recipe']                  = UA_ABSPATH . 'src/core/admin/class-export-recipe.php';
		$classes['Import_Recipe']                  = UA_ABSPATH . 'src/core/admin/class-import-recipe.php';

		// Load migrations
		$this->load_migrations();

		// Load migrations that uses hooks.
		$this->load_migrations_hooks();

		// Load cron handlers.
		$this->load_cron_handlers();

		// Only initialize classes if there're any active recipes OR if user is editing recipe
		$classes = $this->maybe_initialize_automator( $classes );

		do_action( 'automator_after_autoloader' );

		return $classes;
	}

	/**
	 * @param $classes
	 *
	 * @return mixed
	 */
	public function maybe_initialize_automator( $classes ) {
		// Check if running unit-tests
		$unit_tests = is_automator_running_unit_tests();

		// Always load Usage_Reports for analytics
		$classes['Usage_Reports']              = UA_ABSPATH . 'src/core/classes/class-usage-reports.php';
		$classes['Upload_Directory_Sanitizer'] = UA_ABSPATH . 'src/core/services/email/attachment/class-upload-directory-sanitizer.php';
		$classes['Set_Up_Automator']           = UA_ABSPATH . 'src/core/classes/class-set-up-automator.php';
		$classes['Initialize_Automator']       = UA_ABSPATH . 'src/core/classes/class-initialize-automator.php';

		// Load Anon part if Pro is not active
		if ( ! defined( 'AUTOMATOR_PRO_FILE' ) ) {
			$classes['Automator_Handle_Anon'] = UA_ABSPATH . 'src/core/anon/class-automator-handle-anon.php';
		}

		return $classes;
	}

	/**
	 * Check if any recipes are active (published status).
	 *
	 * Note: This method is kept for analytics and backwards compatibility.
	 * It no longer affects class loading decisions - all classes load regardless.
	 *
	 * @return bool
	 */
	public function any_active_recipe() {
		// Check if cache exists
		$results = Automator()->cache->get( 'automator_any_recipes_active', 'automator' );

		if ( ! empty( $results ) && 'yes' === $results ) {
			return true;
		}

		if ( ! empty( $results ) && 'no' === $results ) {
			return false;
		}

		if ( empty( $results ) ) {
			$counts  = wp_count_posts( AUTOMATOR_POST_TYPE_RECIPE );
			$results = 0 !== absint( $counts->publish ?? 0 );
			$val     = 'yes';
			if ( false === $results ) {
				$val = 'no';
			}

			// Instead of transient, lets use cache
			Automator()->cache->set( 'automator_any_recipes_active', $val, 'automator', 2 * MINUTE_IN_SECONDS );
		}

		return $results;
	}

	/**
	 * Load migrations that uses hooks.
	 *
	 * @since 8.0.4 Hooks the multi-hook trigger repair's run_again().
	 *
	 * @return void
	 */
	public function load_migrations_hooks() {
		// Options migration.
		$options_migration = new \Uncanny_Automator\Migrations\Automator_Options_Migration();
		$options_migration->register_hooks();

		// Block storage: the loop fold, the legacy projection and the delete cascade.
		$block_migration = \Uncanny_Automator\App\Recipe_Builder\Block\Migration\Migration_Hooks::create_with_defaults();
		$block_migration->register_hooks();

		// Run-details modal flow translator: project uo-block tree into the
		// legacy `actions_flow` meta the run-details modal reads, before the
		// legacy logger fires at priority 30.
		( new \Uncanny_Automator\App\Recipe_Builder\Block\Resolvers\Run_Log_Flow_Translator() )->register_hooks();

		// Multi-hook trigger repair: run it again after a plugin is activated. A trigger whose
		// integration was inactive when the repair ran was skipped.
		add_action( 'activated_plugin', array( Migrations\Migrate_Multi_Hook_Triggers::class, 'run_again' ) );
		add_action( 'automator_migrate_multi_hook_triggers_run_again', array( Migrations\Migrate_Multi_Hook_Triggers::class, 'run_again' ) );
	}

	/**
	 * load_migrations
	 *
	 * Each migration file registers its migration when it is included, so every one is
	 * required here: the classmap would load a class only when code names it, and nothing
	 * does. The four pre-7.0 ones were left out from 7.2.0, so a site that upgraded past
	 * them since then runs them now.
	 *
	 * @since 8.0.0 Loads the trigger hook, nested token and option type migrations again.
	 * @since 8.0.4 Loads the multi-hook trigger repair.
	 * @since 8.3.0 Loads Amelia's unified-hook migration, which Amelia's integration ran while every integration was built.
	 *
	 * @return void
	 */
	public function load_migrations() {
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-triggers.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-nested-tokens.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-nested-tokens-pro.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-option-types.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-error-log.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-orphan-readable-meta.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-remove-completed-recipes-option.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-seed-launcher-defaults.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-trigger-custom-value-meta.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-ai-intro-notice.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-multi-hook-triggers.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-app-event-columns.php';
		require_once UA_ABSPATH . 'src/core/migrations/class-migrate-amelia-unified-hook.php';

		// The Redirect integration's closure retirement lives with that integration (classmap-loaded) but is
		// registered here: integrations load on demand, and no recipe uses REDIRECT_TO_URL until it ran.
		new Integrations\Redirect\Migrations\Closure_Retirement_Migration();

		// Gemini keys in run-log errors. The action log goes first: the 7.3 backfill copies its errors into the
		// error log, so once it is clean every later copy is clean too.
		new Migrations\Migrate_Gemini_Key_Scrub(
			array(
				'uap_action_log' => \Uncanny_Automator\App\Infrastructure\Database\Database::get_execution_log_store(),
				'uap_error_log'  => \Uncanny_Automator\App\Infrastructure\Database\Database::get_action_error_store(),
			)
		);

		// The orphaned-label repair can only tell a maintained readable from a
		// stale one by reading each item's field definitions, and integrations
		// are otherwise loaded on demand. Force a full load for the admin
		// requests the migration runs on, and only until it has finished.
		if ( is_admin() && Migrations\Migrate_Orphan_Readable_Meta::is_pending() ) {
			add_filter( 'automator_should_load_all_integrations', '__return_true' );
		}

		// The multi-hook repair compares each stored trigger hook with the list its code
		// registers, so it needs every integration's trigger definitions too.
		if ( is_admin() && Migrations\Migrate_Multi_Hook_Triggers::is_pending() ) {
			add_filter( 'automator_should_load_all_integrations', '__return_true' );
		}
	}

	/**
	 * Load cron handlers for background tasks.
	 *
	 * @return void
	 */
	public function load_cron_handlers() {
		$recovery = new \Uncanny_Automator\App\Recipe_Runner\Cron\Stuck_Recipe_Recovery();
		$recovery->register();

		register_deactivation_hook( AUTOMATOR_BASE_FILE, array( '\Uncanny_Automator\App\Recipe_Runner\Cron\Stuck_Recipe_Recovery', 'unregister' ) );
		register_deactivation_hook( AUTOMATOR_BASE_FILE, array( '\Uncanny_Automator\App\Recipe_Runner\Background\Background_Site_Retry', 'unregister_sweep' ) );
		register_deactivation_hook( AUTOMATOR_BASE_FILE, array( Token_Cleanup::class, 'deactivate' ) );

		// Purge expired run snapshots hourly.
		add_action(
			'automator_purge_run_snapshots',
			function () {
				if ( isset( Automator()->recipe_runner ) ) {
					Automator()->recipe_runner->snapshot_store()->purge_expired();
				}
			}
		);

		if ( ! wp_next_scheduled( 'automator_purge_run_snapshots' ) ) {
			wp_schedule_event( time(), 'hourly', 'automator_purge_run_snapshots' );
		}
	}

	/**
	 *
	 */
	public function load_traits() {
		// All trait, abstract, and helper files under src/core/lib/recipe-parts/ and
		// src/core/lib/settings/ are covered by the "classmap": ["src/"] entry in
		// composer.json. Composer loads each file on first use — no require_once needed.
		do_action( 'automator_before_traits' );
		do_action( 'automator_after_traits' );
	}

	/**
	 * Adds `utm_r` parameters to all Automator Pro Links.
	 *
	 * @return void.
	 */
	public function global_utm_r_links() {

		$uncanny_automator_enabled_global_utm = apply_filters( 'uncanny_automator_enabled_global_utm', true );

		$uncannyautomator_source = automator_get_option( 'uncannyautomator_source' );

		if ( false === $uncannyautomator_source || empty( $uncannyautomator_source ) ) {
			return;
		}

		if ( ! $uncanny_automator_enabled_global_utm ) {
			return;
		}
		?>
		<script>

			jQuery(document).ready(function ($) {

				"use strict";

				var automator_pro_links = 'a[href^="https://automatorplugin.com"]';

				var _update_url_parameter = function (uri, key, value) {

					// remove the hash part before operating on the uri
					var i = uri.indexOf('#');
					var hash = i === -1 ? '' : uri.substr(i);
					uri = i === -1 ? uri : uri.substr(0, i);

					var re = new RegExp("([?&])" + key + "=.*?(&|$)", "i");
					var separator = uri.indexOf('?') !== -1 ? "&" : "?";
					if (uri.match(re)) {
						uri = uri.replace(re, '$1' + key + "=" + value + '$2');
					} else {
						uri = uri + separator + key + "=" + value;
					}
					return uri + hash;  // finally append the hash as well
				}

				var source = "<?php echo esc_js( $uncannyautomator_source ); ?>";

				// Add utmr to all automator upgrade links.
				$.each($(automator_pro_links), function () {
					var link_with_utmr = _update_url_parameter($(this).attr('href'), 'utm_r', '<?php echo esc_js( $uncannyautomator_source ); ?>');
					$(this).attr('href', link_with_utmr);
				});

				// Add utmr to all automator upgrade links which are not accessible on document ready.
				$(document).on('mouseover', automator_pro_links, function (e) {
					var link_with_utmr = _update_url_parameter($(this).attr('href'), 'utm_r', '<?php echo esc_js( $uncannyautomator_source ); ?>');
					$(this).attr('href', link_with_utmr);
				});

			});
		</script>
		<?php
	}

	/**
	 * Initiate the set-up wizard.
	 */
	public function initiate_setup_wizard() {
		if ( self::$is_admin_sect && ! defined( 'DOING_AJAX' ) ) {
			$setup_wizard = new Setup_Wizard();
		}

		if ( defined( 'DOING_AJAX' ) ) {
			// The waiting screen polls this for the AI connection.
			add_action(
				'wp_ajax_' . Setup_Wizard::STATUS_AJAX_ACTION,
				array(
					'\Uncanny_Automator\Setup_Wizard',
					'ajax_connection_status',
				)
			);
		}
	}

	/**
	 * Mount the walkthrough host on every Automator admin screen so a walkthrough can resume across pages.
	 */
	public function initiate_walkthroughs() {
		if ( self::$is_admin_sect && ! defined( 'DOING_AJAX' ) ) {
			new Automator_Walkthrough_Host();
		}
	}

	/**
	 * automator_schedule_healthchecks
	 *
	 * @return void
	 */
	public function automator_schedule_healthchecks() {

		if ( ! wp_next_scheduled( 'automator_weekly_healthcheck' ) ) {
			wp_schedule_event( time(), 'weekly', 'automator_weekly_healthcheck' );
		}

		if ( ! wp_next_scheduled( 'automator_daily_healthcheck' ) ) {
			wp_schedule_event( time(), 'daily', 'automator_daily_healthcheck' );
		}
	}

	/**
	 * Callback method to `deleted_user` action hook.
	 *
	 * The user's run snapshots, which hold their trigger data, are always deleted. Their runs are deleted only when
	 * "Delete recipe records when user is deleted" is on.
	 *
	 * @since 8.0.0 Always deletes the user's run snapshots.
	 *
	 * @param int $id
	 * @param int|null $reassign
	 * @param \WP_User $user
	 *
	 * @return bool True if the purge_logs method has been invoked. Otherwise, false.
	 */
	public function auto_prune_user_logs_handler( $id, $reassign, $user ) {

		$this->purge_user_run_snapshots( absint( $id ) );

		$should_delete_user_records = automator_get_option( 'automator_delete_user_records_on_user_delete', false );

		// Bail on settings disabled. '0' is considered empty.
		if ( empty( $should_delete_user_records ) ) {
			return false;
		}

		$this->purge_user_runs( $id );

		return true;
	}

	/**
	 * Callback method to `remove_user_from_blog` action hook: a user removed from a site without being deleted loses
	 * their run snapshots, which hold their trigger data, on that site. Their runs stay; only deleting the user
	 * deletes them, and only when "Delete recipe records when user is deleted" is on.
	 *
	 * WordPress has switched to the site the user is being removed from, so the current site is that site.
	 *
	 * @since 8.0.0
	 *
	 * @param int $user_id The user being removed from the site.
	 *
	 * @return void
	 */
	public function purge_removed_user_run_snapshots( $user_id ) {
		$this->purge_site_user_records( get_current_blog_id(), absint( $user_id ), false );
	}

	/**
	 * Callback method to `wpmu_delete_user` action hook: on every site of the network that has Automator's tables,
	 * deletes the user's run snapshots, and their runs when that site's own "Delete recipe records when user is
	 * deleted" is on.
	 *
	 * `deleted_user` fires on the current site only, and a network user may have run recipes on any site, a site
	 * they are not a member of included. A site without Automator's tables never ran Automator and is skipped.
	 *
	 * @since 8.0.0
	 *
	 * @param int $id The user being deleted from the network.
	 *
	 * @return void
	 */
	public function purge_network_user_records( $id ) {

		$user_id = absint( $id );
		$offset  = 0;

		do {
			$site_ids = get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => 100,
					'offset'                 => $offset,
					'orderby'                => 'id',
					'order'                  => 'ASC',
					'update_site_meta_cache' => false,
				)
			);

			foreach ( $site_ids as $site_id ) {
				$this->purge_site_user_records( (int) $site_id, $user_id, true );
			}

			$offset     += 100;
			$batch_count = count( $site_ids );
		} while ( 100 === $batch_count );
	}

	/**
	 * Deletes a site's records of a user: their run snapshots, and with `$with_runs` their runs when the site's own
	 * "Delete recipe records when user is deleted" is on. A site without Automator's tables gets no query beyond the
	 * table check.
	 *
	 * @since 8.0.0
	 *
	 * @param int  $site_id   The site.
	 * @param int  $user_id   The user.
	 * @param bool $with_runs Whether the user's runs go too, as the site's setting says.
	 *
	 * @return void
	 */
	private function purge_site_user_records( int $site_id, int $user_id, bool $with_runs ) {

		$tables    = $this->site_automator_tables( $site_id );
		$snapshots = in_array( 'uap_run_snapshots', $tables, true );
		$runs      = $with_runs && in_array( 'uap_recipe_log', $tables, true ) && in_array( 'uap_options', $tables, true );

		if ( ! $snapshots && ! $runs ) {
			return;
		}

		switch_to_blog( $site_id );

		try {
			if ( $snapshots ) {
				$this->purge_user_run_snapshots( $user_id );
			}

			if ( $runs && $this->current_site_deletes_user_records() ) {
				$this->purge_user_runs( $user_id );
			}
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * The names of a site's Automator tables, without the site's table prefix.
	 *
	 * @since 8.0.0
	 *
	 * @param int $site_id The site.
	 *
	 * @return string[]
	 */
	private function site_automator_tables( int $site_id ) {

		global $wpdb;

		$prefix = $wpdb->get_blog_prefix( $site_id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Which of Automator's tables the site has; must not be cached.
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'uap_' ) . '%' ) );

		return array_map(
			static function ( $table ) use ( $prefix ) {
				return substr( (string) $table, strlen( $prefix ) );
			},
			$tables
		);
	}

	/**
	 * Whether the current site's "Delete recipe records when user is deleted" is on, read from its own tables.
	 *
	 * `automator_get_option()` keeps the values of the site the request started on, and a read that bypasses that
	 * cache stores the result in it, so after `switch_to_blog()` it would answer for the wrong site or leave this
	 * site's value behind for the first one.
	 *
	 * @since 8.0.0
	 *
	 * @return bool
	 */
	private function current_site_deletes_user_records() {

		$key   = 'automator_delete_user_records_on_user_delete';
		$value = ( new Automator_Options_Query() )->get_option_value( $key );

		// Off when unset, and '0' is off, as auto_prune_user_logs_handler() reads it.
		return null !== $value && ! empty( Automator_Option_Formatter::format_value( $value, null, null, $key ) );
	}

	/**
	 * Deletes the current site's runs of a user, with their logs.
	 *
	 * @since 8.0.0
	 *
	 * @param int $user_id The user.
	 *
	 * @return void
	 */
	private function purge_user_runs( $user_id ) {

		$prune_logs = new Prune_Logs( false );
		$user_logs  = $prune_logs->get_user_logs( $user_id );

		foreach ( $user_logs as $user_log ) {
			$prune_logs->purge_logs( $user_log['automator_recipe_id'], $user_log['ID'], $user_log['run_number'] );
		}
	}

	/**
	 * Deletes the current site's run snapshots of a user; a failed delete is logged, as the user is deleted anyway.
	 *
	 * @since 8.0.0
	 *
	 * @param int $user_id The deleted user.
	 *
	 * @return void
	 */
	private function purge_user_run_snapshots( int $user_id ) {
		try {
			Database::get_run_snapshot_store()->purge_user( $user_id );
		} catch ( Store_Exception $e ) {
			automator_log( $e->getMessage(), 'deleted_user', true );
		}
	}

	/**
	 * Get the instance of a core class.
	 *
	 * @param string $class_name
	 *
	 * @return mixed - The instance of the class if it exists, otherwise null.
	 */
	public static function get_core_class_instance( $class_name ) {

		if ( isset( self::$core_class_inits[ $class_name ] ) ) {
			return self::$core_class_inits[ $class_name ];
		}

		return null;
	}

	/**
	 * Runs once per plugin version to clean up legacy cron hooks.
	 *
	 * Fires on admin_init so it catches every install path: WP admin updater,
	 * upload-replace, WP-CLI, and manual file replacement.
	 *
	 * @since 7.0
	 * @return void
	 */
	public function maybe_cleanup_legacy_crons() {
		$cleaned_version = automator_get_option( 'automator_legacy_crons_cleaned_version', '' );

		if ( AUTOMATOR_PLUGIN_VERSION === $cleaned_version ) {
			return;
		}

		self::cleanup_legacy_cron_hooks();

		automator_update_option( 'automator_legacy_crons_cleaned_version', AUTOMATOR_PLUGIN_VERSION );
	}

	/**
	 * Cleanup legacy cron hooks that were replaced by the new Trigger Engine.
	 *
	 * Prior to v7.0, post taxonomy triggers used a cron-based system because the
	 * save_post hook fired before taxonomy assignment. The new Trigger Engine uses
	 * wp_after_insert_post (WordPress 5.6+) which fires AFTER taxonomy assignment,
	 * making the cron system redundant.
	 *
	 * @since 7.0
	 * @return void
	 */
	public static function cleanup_legacy_cron_hooks() {
		$legacy_cron_hooks = array(
			'automator_wp_post_published_in_taxonomy_posts_published',
			'automator_userspost_posts_published',
		);

		foreach ( $legacy_cron_hooks as $cron_hook ) {
			wp_unschedule_hook( $cron_hook );
		}
	}

	/**
	 * Runs once per plugin version to delete option-table tombstones left by the
	 * three hook-rename migrations retired in 7.4 (EDD_SL, LearnDash quiz action,
	 * WP USERROLEREMOVED).
	 *
	 * The migration classes were deleted because their target triggers now declare
	 * the post-rename hook in their Trigger_Definition (code-defined hooks). The
	 * "already migrated" flags they left in the options table are dead rows.
	 *
	 * EDD_SL stored a standalone uap_edd_sl_hook_migrated option. The other two
	 * extended the shared Migration abstract, which writes its sentinel into a
	 * key inside the automator_migrations array option — we strip those keys but
	 * leave the array (other migrations still use it).
	 *
	 * Fires on admin_init so it catches every install path: WP admin updater,
	 * upload-replace, WP-CLI, and manual file replacement.
	 *
	 * @since 7.4
	 * @return void
	 */
	public function maybe_cleanup_hook_migration_tombstones() {
		$cleaned_version = automator_get_option( 'automator_hook_migration_tombstones_cleaned_version', '' );

		if ( AUTOMATOR_PLUGIN_VERSION === $cleaned_version ) {
			return;
		}

		self::cleanup_hook_migration_tombstones();

		automator_update_option( 'automator_hook_migration_tombstones_cleaned_version', AUTOMATOR_PLUGIN_VERSION );
	}

	/**
	 * Delete the three hook-rename migration sentinels.
	 *
	 * Idempotent: missing keys are no-ops on both option helpers.
	 *
	 * @since 7.4
	 * @return void
	 */
	public static function cleanup_hook_migration_tombstones() {

		// EDD_SL stored its own standalone option flag.
		automator_delete_option( 'uap_edd_sl_hook_migrated' );

		// LearnDash and WP USERROLEREMOVED migrations registered themselves under
		// the shared Migration abstract, which writes to the automator_migrations
		// array option keyed by the migration name.
		$tombstone_keys = array(
			'learndash_quiz_action_v2',
			'wp_user_role_removed_action_v2',
		);

		\Uncanny_Automator\Migrations\Migration::change_stamps(
			static function ( array $migrations ) use ( $tombstone_keys ) {
				// Unchanged when none is stored: nothing is written.
				return array_diff_key( $migrations, array_flip( $tombstone_keys ) );
			}
		);
	}
}
