<?php
/*
 * Plugin Name:         Uncanny Automator
 * Description:         Connect your WordPress plugins, sites and apps together with powerful automations. Save time and money with the #1 automation plugin for WordPress!
 * Author:              Uncanny Automator, Uncanny Owl
 * Author URI:          https://automatorplugin.com/
 * Plugin URI:          https://automatorplugin.com/
 * Text Domain:         uncanny-automator
 * Domain Path:         /languages
 * License:             GPLv3
 * License URI:         https://www.gnu.org/licenses/gpl-3.0.html
 * Version:             8.3.0
 * Requires at least:   6.2
 * Requires PHP:        7.4
 */

use Uncanny_Automator\Actionify_Triggers;
use Uncanny_Automator\Automator_Functions;
use Uncanny_Automator\Automator_Load;
use Uncanny_Automator\DB_Tables;
use Uncanny_Automator\Services\Action_Scheduler;
use Uncanny_Automator\App\Application\Application_Bootstrap;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'AUTOMATOR_PLUGIN_VERSION' ) ) {
	/*
	 * Specify Automator version.
	 */
	define( 'AUTOMATOR_PLUGIN_VERSION', '8.3.0' );
}

if ( ! defined( 'AUTOMATOR_BASE_FILE' ) ) {
	/*
	 * Specify Automator base file.
	 */
	define( 'AUTOMATOR_BASE_FILE', __FILE__ );
}

if ( ! defined( 'UNCANNY_AUTOMATOR_ASSETS_DIR' ) ) {
	/*
	 * Specify Automator assets directory.
	 */
	define( 'UNCANNY_AUTOMATOR_ASSETS_DIR', plugin_dir_path( __FILE__ ) . 'src/assets/' );
}

if ( ! defined( 'UNCANNY_AUTOMATOR_ASSETS_URL' ) ) {
	/*
	 * Specify Automator assets URL.
	 */
	define( 'UNCANNY_AUTOMATOR_ASSETS_URL', plugin_dir_url( __FILE__ ) . 'src/assets/' );
}

if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
	add_action( 'admin_notices', 'automator_version_check_admin_notice', - 99999 );
	// Function to display admin notice
	/**
	 * Automator version check admin notice.
	 */
	function automator_version_check_admin_notice() {
		?>
		<div class="notice notice-error"
			style="border-left: 4px solid #dc3232; font-weight: bold; background-color: #fff4e5; color: #000;">
			<p>
			<?php
				// translators: %s: The version number of Uncanny Automator.
				printf( esc_html__( 'Notice: Uncanny Automator v%s requires PHP 7.4 or higher to run properly. Your current PHP version is below this requirement, so the plugin has been deactivated and all automations have stopped. Please upgrade your PHP version to ensure that your automations and other plugin features work correctly.', 'uncanny-automator' ), esc_html( AUTOMATOR_PLUGIN_VERSION ) );
			?>
				</p>
		</div>
		<?php
	}

	// Stop loading the plugin
	return;
}


if ( ! defined( 'UA_ABSPATH' ) ) {
	/**
	 * Automator ABSPATH for file includes
	 */
	define( 'UA_ABSPATH', dirname( AUTOMATOR_BASE_FILE ) . DIRECTORY_SEPARATOR ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Established public constant used by Automator and add-ons.
}


// Load database tables early
require UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'class-db-tables.php';

// Load database tables.
DB_Tables::register_tables();

// Autoload files
require UA_ABSPATH . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// Action Scheduler runs delayed, scheduled and background work for Automator and Pro. It must be required now,
// before plugins_loaded: each bundled copy (WooCommerce's, an older Pro's) registers there, and the newest one loads.
if ( is_file( UA_ABSPATH . 'vendor' . DIRECTORY_SEPARATOR . 'woocommerce' . DIRECTORY_SEPARATOR . 'action-scheduler' . DIRECTORY_SEPARATOR . 'action-scheduler.php' ) ) {
	require_once UA_ABSPATH . 'vendor' . DIRECTORY_SEPARATOR . 'woocommerce' . DIRECTORY_SEPARATOR . 'action-scheduler' . DIRECTORY_SEPARATOR . 'action-scheduler.php';
	add_action( 'action_scheduler_init', array( Action_Scheduler::class, 'load_shutdown_lock' ) );
}

// Strict load order: tier 1 constants → tier 2 functions → tier 3 runtime constants.
// See src/constants.php, src/global-functions.php, src/globals.php for the rules
// each tier must obey. Don't reorder these without understanding the dependency chain.
// constants.php is intentionally NOT in composer's files autoload — that would beat
// mu-plugins to the punch and break legitimate constant overrides like
// AUTOMATOR_STORE_URL / AUTOMATOR_LICENSING_URL / AUTOMATOR_API_URL.
require_once UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'constants.php';
require_once UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'global-functions.php';
require_once UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'globals.php';

/*
 * Eager schema install — runs once on first request.
 *
 * On a brand-new install WordPress's plugin_sandbox_scrape() includes this file
 * BEFORE the activation hook executes, so anything downstream that touches
 * uap_options would error out. We install the full schema up-front from the
 * single source of truth (Automator_DB::get_schema). dbDelta is idempotent, so
 * the activation hook's later create_tables() call is a safe no-op.
 *
 * Hot path: a single autoloaded wp_option lookup, then early return.
 * The marker is prefixed with `automator_` so uninstall.php sweeps it up
 * automatically alongside the rest of the plugin's options.
 */
( static function () {
	if ( get_option( 'automator_schema_installed' ) ) {
		return;
	}
	\Uncanny_Automator\Automator_DB::create_tables();
	update_option( 'automator_schema_installed', AUTOMATOR_DATABASE_VERSION, true );
} )();

/**
 * Case-insensitive fallback autoloader.
 *
 * Appended after Composer's autoloader so it only fires when Composer's
 * case-sensitive classmap lookup misses. Handles legacy class-name
 * capitalisation inconsistencies across 200+ integrations without requiring
 * individual per-class fixes.
 *
 * The lowercase → file map is built at build time (autoload_classmap_ci.php,
 * written by generate_load_files.php), so a request only includes it: with
 * opcache the array is shared rather than rebuilt. Only Automator's own names
 * can be in it, so any other miss (another plugin's class_exists(), Page
 * Builder's PSR-4 classes) returns before the map is read.
 *
 * The classmap can reference files that are not on disk (optimized release
 * classmaps on a partially updated install, or a tree/vendor desync).
 * Composer soft-fails on those — its bare include only raises a warning —
 * so this fallback must not upgrade the same miss into a fatal; the
 * is_file() check keeps a stale entry a recoverable class-not-found.
 *
 * @since 8.3.0 Reads the lowercase map generated at build time, and returns at once for names outside Automator's.
 *
 * @param string $class Fully-qualified class name requested by PHP.
 * @return void
 */
function automator_autoloader( $class ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.classFound -- Retain the public parameter name for named-argument compatibility.
	if ( 0 !== strncasecmp( $class, 'Uncanny_Automator\\', 18 ) && 0 !== strcasecmp( $class, 'Automator_Deactivation_Survey' ) ) {
		return;
	}

	static $ci_map = null;
	static $root   = '';
	if ( null === $ci_map ) {
		$composer_dir = UA_ABSPATH . 'vendor' . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR;
		if ( is_file( $composer_dir . 'autoload_classmap_ci.php' ) ) {
			// Its files are relative to the plugin folder; Composer's map holds absolute ones.
			$ci_map = require $composer_dir . 'autoload_classmap_ci.php';
			$root   = UA_ABSPATH;
		} else {
			$ci_map = automator_lowercase_class_map( $composer_dir . 'autoload_classmap.php' );
		}
	}
	$file = $ci_map[ strtolower( $class ) ] ?? null;
	if ( null !== $file && is_file( $root . $file ) ) {
		require_once $root . $file;
	}
}
spl_autoload_register( 'automator_autoloader' );

/**
 * Lowercase Composer's class map at runtime.
 *
 * Only for a vendor folder generated before autoload_classmap_ci.php existed
 * (a checkout whose Composer scripts have not run since): every build writes
 * that file, and the release zip requires it.
 *
 * @since 8.3.0
 *
 * @param string $classmap_file Path to Composer's autoload_classmap.php.
 * @return array<string, string> Lowercase class name => file.
 */
function automator_lowercase_class_map( $classmap_file ) {
	$ci_map = array();

	if ( ! file_exists( $classmap_file ) ) {
		return $ci_map;
	}

	foreach ( require $classmap_file as $fqcn => $file ) {
		$ci_map[ strtolower( $fqcn ) ] = $file;
	}

	return $ci_map;
}

// Back-compat: synthesize flat Free base classes a modernized integration removed
// (e.g. *_Tokens / *_Helpers) that an OLD Pro (< 7.3) still `extends`, so a Free/Pro
// version mismatch degrades gracefully instead of a class-not-found WSOD at declaration
// time. Last-resort autoloader; no-op unless old Pro (< 7.3) is active (checked lazily).
require_once UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'integration-loader' . DIRECTORY_SEPARATOR . 'class-legacy-pro-class-shim.php';
\Uncanny_Automator\Integration_Loader\Legacy_Pro_Class_Shim::register();

// Add API functions.
require UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'functions.php';
// Add InitializePlugin class for other plugins checking for version.
require UA_ABSPATH . 'src' . DIRECTORY_SEPARATOR . 'legacy.php';

/**
 * @return Automator_Functions
 */
function Automator() { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.FunctionNameInvalid
	// this global variable stores many functions that can be used for integrations, triggers, actions, and closures.
	include_once UA_ABSPATH . 'src/core/lib/class-automator-functions.php';

	return Automator_Functions::get_instance();
}

/**
 * @deprecated 7.2 — Backward compatibility for third-party plugins that reference `global $uncanny_automator`.
 *             Will be removed in a future major version. Use `Automator()` function instead.
 * @global Automator_Functions $uncanny_automator
 */
global $uncanny_automator;
$uncanny_automator = Automator();

if ( AUTOMATOR_PLUGIN_VERSION !== automator_get_option( 'AUTOMATOR_PLUGIN_VERSION', 0 ) ) {
	automator_update_option( 'AUTOMATOR_PLUGIN_VERSION', AUTOMATOR_PLUGIN_VERSION );

	Automator()->cache->reset_integrations_directory( null, null );

	// Pre-build the recipe manifest during plugin update so gating logic has data on first request.
	\Uncanny_Automator\Recipe_Manifest::reset();
}

// Include the Automator_Load class and kickstart Automator.
if ( ! class_exists( 'Automator_Load', false ) ) {
	include_once UA_ABSPATH . 'src/class-automator-load.php';
}

// Initialize API applications (MCP, RESTful).
if ( ! class_exists( 'Application_Bootstrap', false ) ) {
	include_once UA_ABSPATH . 'src/app/Application/Application_Bootstrap.php';
}
$automator_application_bootstrap = new Application_Bootstrap();
$automator_application_bootstrap->init();

Automator_Load::get_instance();

$automator_actionify = new Actionify_Triggers\Trigger_Engine();
$automator_actionify->init();
