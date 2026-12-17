<?php
/**
 * Tier 2: Helper functions.
 *
 * This file defines all `automator_*` global helper functions. It loads after
 * src/constants.php (tier 1) and before src/globals.php (tier 3).
 *
 * Rules for this file:
 *   - Function definitions only. Do NOT execute anything at file scope, with
 *     ONE exception: the `defined( 'ABSPATH' ) || exit;` early-exit guard at
 *     the top of the file is fine — it doesn't call any WP function and
 *     doesn't touch any Automator constant.
 *   - Functions MAY reference AUTOMATOR_POST_TYPE_* and other tier 1 constants
 *     inside their bodies (lazy — evaluated when called, not when defined).
 *   - Functions MAY call WP functions inside their bodies, since by the time
 *     they're invoked WordPress will be loaded.
 *   - Do NOT add top-level constant lookups, apply_filters() calls, or any
 *     other code outside function bodies. That would break the load chain
 *     because globals.php (tier 3) hasn't loaded yet.
 *
 * Tier 1 → 2 → 3 load order is enforced in uncanny-automator.php.
 *
 * @package Uncanny_Automator
 */

defined( 'ABSPATH' ) || exit;
//phpcs:disable Universal.Operators.DisallowStandalonePostIncrementDecrement.PostIncrementFound
use Uncanny_Automator\App\Infrastructure\Http\Non_Public_Ranges;
use Uncanny_Automator\App\Infrastructure\Http\Redirect_Hop_Check;
use Uncanny_Automator\Automator_Exception;
use Uncanny_Automator\Automator_Options;
use Uncanny_Automator\Automator_WP_Error;
use Uncanny_Automator\DB_Tables;
use Uncanny_Automator\Services\File\Extension_Support;
use Uncanny_Automator\Set_Up_Automator;
use Uncanny_Automator\Utilities;

use function Uncanny_Automator\App\Infrastructure\automator_license_manager;

// Add other Automator functions.
require_once __DIR__ . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'helper-functions' . DIRECTORY_SEPARATOR . 'automator-helper-functions.php';

/**
 * All recipe ecosystem post types that can trigger a manifest rebuild.
 *
 * Includes uo-loop because trashing/restoring a loop affects whether its
 * children (actions, loop-filters) should be loaded. Any status change on
 * any post type in the recipe tree should invalidate the manifest.
 *
 * Lives in the global namespace (not src/globals.php which declares
 * `namespace Uncanny_Automator;`) so cross-namespace callers — notably Pro's
 * Webhook_Index — can `function_exists()`-guard and call it without having to
 * hardcode the `\Uncanny_Automator\` prefix. Previously namespaced, the silent
 * fall-through caused webhook routes to never register on MCP recipe saves.
 *
 * @since 7.2.0
 *
 * @return string[]
 */
function automator_get_recipe_post_types() {

	return apply_filters(
		'automator_recipe_post_types',
		array(
			AUTOMATOR_POST_TYPE_RECIPE,
			AUTOMATOR_POST_TYPE_TRIGGER,
			AUTOMATOR_POST_TYPE_ACTION,
			AUTOMATOR_POST_TYPE_LOOP,
			AUTOMATOR_POST_TYPE_LOOP_FILTER,
			AUTOMATOR_POST_TYPE_BLOCK,
			AUTOMATOR_POST_TYPE_BLOCK_MODIFIER,
		)
	);
}

/**
 * Post types that must never be offered as a recipe target.
 *
 * Single source of truth for every post-type picker in the recipe builder —
 * `Wp_Helpers::is_post_type_valid()` and its copies across integrations all
 * resolve their exclusions here, so the list cannot drift per integration.
 *
 * Two groups: Automator's own recipe-tree post types, pulled from
 * automator_get_recipe_post_types() so a new internal type is excluded the
 * moment it is registered there, and WordPress's internal bookkeeping types.
 *
 * Applied by automator_is_disabled_post_type(), which is what pickers call.
 *
 * @return string[]
 */
function automator_get_disabled_post_types() {

	$wp_internal = array(
		'attachment',
		'custom_css',
		'customize_changeset',
		'nav_menu_item',
		'oembed_cache',
		'revision',
		'user_request',
		'wp_block',
		'wp_font_face',
		'wp_font_family',
		'wp_global_styles',
		'wp_navigation',
		'wp_template',
		'wp_template_part',
	);

	return apply_filters(
		'automator_wp_get_disabled_post_types',
		array_merge( $wp_internal, automator_get_recipe_post_types() )
	);
}

/**
 * Whether a post type must be kept out of the recipe builder's pickers.
 *
 * The companion to automator_get_disabled_post_types(): that names the
 * exclusions, this applies them. A post type is disabled when it is on that
 * list, or when it lacks the name and labels a dropdown needs to render it.
 *
 * @param \WP_Post_Type|object $post_type The post type object.
 *
 * @return bool True when the post type must not be offered. Otherwise, false.
 */
function automator_is_disabled_post_type( $post_type ) {

	if ( in_array( $post_type->name, automator_get_disabled_post_types(), true ) ) {
		return true;
	}

	return empty( $post_type->name ) || empty( $post_type->labels->name ) || empty( $post_type->labels->singular_name );
}

/**
 * Direct children of a recipe that carry a 'code' + 'integration' postmeta.
 *
 * `uo-block` is deliberately absent: a block carries `block_type` instead of
 * `code` + `integration`, so it does not satisfy this list's defining property.
 * Both callers depend on that meaning — `Automator_Functions::…:1564` and
 * `Recipe_Manifest:801` use membership here to decide whether an item's code
 * and integration can be read.
 *
 * @since 7.2.0
 *
 * @return string[]
 */
function automator_get_direct_recipe_child_types() {

	return apply_filters(
		'automator_direct_recipe_child_types',
		array(
			AUTOMATOR_POST_TYPE_TRIGGER,
			AUTOMATOR_POST_TYPE_ACTION,
		)
	);
}

/**
 * All recognised integration sub-directory names.
 *
 * Used by Initialize_Automator, Set_Up_Automator, Legacy_Integrations,
 * and Addon_Registry to determine which sub-folders to scan and merge.
 *
 * @since 7.2.0
 *
 * @return string[]
 */
function automator_get_default_directories() {

	return apply_filters(
		'automator_integration_default_directories',
		array(
			'actions',
			'helpers',
			'tokens',
			'triggers',
			'conditions',
			'loop-filters',
		)
	);
}

/**
 * Gated recipe part directory names — the subset of default directories
 * that are demand-loaded via the item map / manifest.
 *
 * Excludes 'helpers' and 'tokens' which are always loaded for active integrations.
 *
 * @since 7.2.0
 *
 * @return string[]
 */
function automator_get_gated_directory_types() {

	return apply_filters(
		'automator_gated_directory_types',
		array(
			'triggers',
			'actions',
			'conditions',
			'loop-filters',
		)
	);
}

/**
 * Get recipe ID by it's child item
 *
 * @param $item_id
 *
 * @return int
 */
function automator_get_recipe_id( $item_id ) {
	return Automator()->get->maybe_get_recipe_id( $item_id );
}

/**
 * Add an integration
 *
 * @param $directory
 *
 * @return array|false
 * @since 3.0
 * @version 3.0
 * @throws Automator_Exception
 *
 * @package Uncanny_Automator
 */
function automator_add_integration( $directory ) {
	return Set_Up_Automator::read_directory( $directory );
}

/**
 * Check if integration exists
 *
 * @param $integration
 *
 * @return bool
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_integration_exists( $integration ) {
	$integration = strtolower( $integration );
	if ( ! isset( Set_Up_Automator::$all_integrations[ $integration ] ) ) {
		return false;
	}

	return true;
}

/**
 * Get integration by name
 *
 * @param $name
 *
 * @return string
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_get_integration_by_name( $name ) {
	$integration      = strtolower(
		str_replace(
			array( ' ', '_' ),
			'-',
			$name
		)
	);
	$integration_keys = array_keys( Set_Up_Automator::$all_integrations );
	if ( in_array( $integration, $integration_keys, true ) ) {
		return $integration;
	}
	$return = '';
	switch ( $integration ) {
		case 'wordpress': //phpcs:ignore WordPress.WP.CapitalPDangit.Misspelled,WordPress.WP.CapitalPDangit.MisspelledInText
			$return = 'wp';
			break;
		case 'easy-digital-downloads':
			$return = 'edd';
			break;
		case 'automator':
			$return = 'uncanny-automator';
			break;
	}

	return apply_filters( 'automator_get_integration_key', $return, $integration, $name );
}

/**
 * Add a trigger
 *
 * @param $path
 * @param $integration
 *
 * @return bool
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_add_trigger( $path, $integration ) {
	$integration = strtolower( $integration );
	if ( ! automator_integration_exists( $integration ) ) {
		return false;
	}

	Set_Up_Automator::$all_integrations[ $integration ]['triggers'][] = $path;

	return true;
}

/**
 * Add an action
 *
 * @param $path
 * @param $integration
 *
 * @return bool
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_add_action( $path, $integration ) {
	$integration = strtolower( $integration );
	if ( ! automator_integration_exists( $integration ) ) {
		return false;
	}

	Set_Up_Automator::$all_integrations[ $integration ]['actions'][] = $path;

	return true;
}

/**
 * Add integration directory — LEGACY PATH for third-party add-ons.
 *
 * This is Discovery Path 3 (see Initialize_Automator::load_framework_integrations() docblock).
 * Call it from your plugin on plugins_loaded or on the `automator_add_integration` action;
 * either way the integration registers on Automator's `init` pass.
 *
 * The directory is keyed by its folder name, the name the loader looks it up by, whether
 * the first argument is the integration code or the folder name.
 *
 * @param string $integration_code The integration code (e.g. 'MYINTEGRATION') or the directory's folder name.
 * @param string $directory        Absolute path to the integration directory.
 * @param string $plugin_namespace Optional PHP namespace for the integration.
 *
 * @return bool
 *
 * @since 3.0
 * @since 8.0.0 Keyed by the folder name, and kept when added before `init`.
 * @version 3.0
 * @throws Automator_Exception
 * @package Uncanny_Automator
 */
function automator_add_integration_directory( $integration_code, $directory, $plugin_namespace = '' ) {
	$int_directory = automator_add_integration( $directory );
	if ( ! isset( $int_directory['main'] ) ) {
		return false;
	}
	Set_Up_Automator::register_addon_directory( $int_directory, $plugin_namespace );

	return true;
}

/**
 * Add an integration
 *
 * @param $icon_path
 *
 * @return string
 */
function automator_add_integration_icon( $icon_path, $plugin_path = AUTOMATOR_BASE_FILE ) {
	return Utilities::automator_get_integration_icon( $icon_path, $plugin_path );
}

/**
 * Get the $_POST/$_GET/$_REQUEST variable
 *
 * @param $type
 * @param string $variable Defaults to null.
 * @param $flags
 *
 * @return string
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_filter_input( $variable = null, $type = INPUT_GET, $flags = FILTER_UNSAFE_RAW ) {
	/*
	 * View input types: https://www.php.net/manual/en/function.filter-input.php
	 * View flags at: https://www.php.net/manual/en/filter.filters.sanitize.php
	 */
	return sanitize_text_field( filter_input( $type, $variable, $flags ) );
}

if ( ! function_exists( 'automator_safe_unserialize' ) ) {
	/**
	 * Unserialize a value without instantiating any class but stdClass.
	 *
	 * Mirrors maybe_unserialize() semantics (non-serialized input is returned
	 * as-is). Only stdClass may be restored: it has no magic methods, so no code
	 * runs on decode, and Automator's own stored rows (the action log's `metas`,
	 * for one) are stdClass objects that must stay readable. Any other class,
	 * however deeply nested, decodes as __PHP_Incomplete_Class, which closes the
	 * PHP Object Injection vector (CVE-2026-82627). PHP offers no denylist form of
	 * allowed_classes, and a denylist could not name every gadget a site loads.
	 *
	 * @param mixed $value Possibly-serialized value.
	 *
	 * @return mixed Decoded value with non-stdClass objects neutralised, or the original value.
	 *
	 * @since 7.3.1.4
	 * @since 7.7.0 Restores stdClass.
	 * @package Uncanny_Automator
	 */
	function automator_safe_unserialize( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$trimmed = trim( $value );
		if ( ! is_serialized( $trimmed ) ) {
			return $value;
		}
		// Silenced like maybe_unserialize(): corrupt data returns false without a notice.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- only stdClass, which has no magic methods, may be restored.
		return @unserialize( $trimmed, array( 'allowed_classes' => array( 'stdClass' ) ) );
	}
}

if ( ! function_exists( 'automator_unserialize_objects_of' ) ) {
	/**
	 * Unserialize a value Automator stored from a plugin's object, restoring that plugin's classes.
	 *
	 * Only for token meta Automator serialized itself from a hook's object (an ad,
	 * a referral, a model), never for data a visitor or another plugin wrote.
	 * Restores stdClass and each class named in the value that is, or extends, one
	 * of $families; every other class still decodes as __PHP_Incomplete_Class.
	 * allowed_classes needs exact names, and plugins store subclasses (one per ad
	 * type, one per model), so the family is matched with is_a().
	 *
	 * @param mixed    $value    Possibly-serialized value.
	 * @param string[] $families Classes, or their parents, the value may hold.
	 *
	 * @return mixed Decoded value, or the original value when it is not serialized.
	 *
	 * @since 7.7.0
	 * @package Uncanny_Automator
	 */
	function automator_unserialize_objects_of( $value, array $families ) {
		if ( ! is_string( $value ) || ! is_serialized( trim( $value ) ) ) {
			return automator_safe_unserialize( $value );
		}
		$allowed_classes = array( 'stdClass' );
		preg_match_all( '/[OC]:\d+:"([^"]+)"/', $value, $matches );
		foreach ( array_unique( $matches[1] ) as $class ) {
			foreach ( $families as $family ) {
				if ( is_a( $class, $family, true ) ) {
					$allowed_classes[] = $class;
					break;
				}
			}
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged -- only stdClass and the named families may be restored.
		return @unserialize( trim( $value ), array( 'allowed_classes' => $allowed_classes ) );
	}
}


/**
 * Automator filter has var - check if the $_POST/$_GET/$_REQUEST has the variable
 *
 * @param $type
 * @param null $variable
 * @param $flags
 *
 * @return mixed
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_filter_has_var( $variable = null, $type = INPUT_GET ) {
	return filter_has_var( $type, $variable );
}

/**
 * Automator filter input array - get the $_POST/$_GET/$_REQUEST array variable
 *
 * @param $type
 * @param null $variable
 * @param $flags
 *
 * @return mixed
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_filter_input_array( $variable = null, $type = INPUT_GET, $flags = array() ) {
	if ( empty( $flags ) ) {
		$flags = array(
			'filter' => FILTER_UNSAFE_RAW,
			'flags'  => FILTER_REQUIRE_ARRAY,
		);
	}
	/*
	 * View input types: https://www.php.net/manual/en/function.filter-input.php
	 * View flags at: https://www.php.net/manual/en/filter.filters.sanitize.php
	 */
	$args = array( $variable => $flags );
	$val  = filter_input_array( $type, $args );

	return isset( $val[ $variable ] ) ? $val[ $variable ] : array();
}

/**
 * Get a sanitized value from $_REQUEST.
 *
 * Wraps the common isset → wp_unslash → urldecode → sanitize_text_field pattern.
 *
 * @param string $variable The $_REQUEST key (e.g. 'page', 'action', 'tab').
 *
 * @return string Sanitized value or empty string if not set.
 *
 * @since 7.2
 */
function automator_request_input( $variable ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$value = isset( $_REQUEST[ $variable ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $variable ] ) ) : '';

	return sanitize_text_field( urldecode( $value ) );
}

/**
 * Automator exception
 *
 * @param mixed $message
 * @param $code
 *
 * @since 3.0
 * @version 3.0
 * @throws Automator_Exception
 *
 * @package Uncanny_Automator
 */
function automator_exception( $message, $code = 999 ) {
	throw new Automator_Exception( esc_html( $message ), esc_html( $code ) );
}

/**
 * Add Error
 *
 * @param $message
 * @param mixed $error_code
 * @param mixed $data
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_wp_error( $message, $error_code = 'something_wrong', $data = '' ) {
	Automator()->wp_error->add_error( $error_code, $message, $data );
}


/**
 * Show error messages
 *
 * @param $error_code
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_wp_error_messages( $error_code = '' ) {
	Automator()->wp_error->get_messages( $error_code );
}

/**
 * Show error message
 *
 * @param string|mixed $error_code
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_wp_error_get_message( $error_code = 'something_wrong' ) {
	Automator()->wp_error->get_message( $error_code );
}

/**
 * Check if thing is an error
 *
 * @param mixed $thing
 *
 * @return bool
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_error( $thing ) {
	return $thing instanceof Automator_WP_Error;
}

/**
 * Check if VIEWS exits
 *
 * @param $type
 *
 * @return bool
 */
function automator_db_view_exists( $type = 'recipe' ) {
	return \Uncanny_Automator\Automator_DB::is_view_exists( $type );
}

/**
 * Global function to create and log custom messages.
 *
 * @param mixed $message
 * @param mixed $subject
 * @param bool $force_log
 * @param mixed $log_file
 * @param false $backtrace
 *
 * @since 3.0
 * @version 3.0
 * @package Uncanny_Automator
 */
function automator_log( $message = '', $subject = '', $force_log = false, $log_file = 'debug', $backtrace = false ) {
	Utilities::log( $message, $subject, $force_log, $log_file, $backtrace );
}

/**
 * Global function to write a log file that holds only the latest message.
 *
 * Same gate as automator_log(); the file's previous contents are discarded first.
 *
 * @param mixed  $message
 * @param mixed  $subject
 * @param bool   $force_log
 * @param string $log_file
 *
 * @package Uncanny_Automator
 */
function automator_log_snapshot( $message = '', $subject = '', $force_log = false, $log_file = 'debug' ) {
	Utilities::log_snapshot( $message, $subject, $force_log, $log_file );
}

/**
 * Purge recipe logs
 *
 * @param $recipe_id
 * @param $automator_recipe_log_id
 */
function automator_purge_recipe_logs( $recipe_id, $automator_recipe_log_id ) {
	Automator()->db->recipe->delete_logs( $recipe_id, $automator_recipe_log_id );
}

/**
 * Purge trigger logs
 *
 * @param $recipe_id
 * @param $automator_recipe_log_id
 */
function automator_purge_trigger_logs( $recipe_id, $automator_recipe_log_id ) {
	Automator()->db->trigger->delete_logs( $recipe_id, $automator_recipe_log_id );
}

/**
 * Purge action logs
 *
 * @param $recipe_id
 * @param $automator_recipe_log_id
 */
function automator_purge_action_logs( $recipe_id, $automator_recipe_log_id ) {
	Automator()->db->action->delete_logs( $recipe_id, $automator_recipe_log_id );
}

/**
 * Purge api logs
 *
 * @param $recipe_id
 * @param $automator_recipe_log_id
 */
function automator_purge_api_logs( $recipe_id, $automator_recipe_log_id ) {
	Automator()->db->api->delete_logs( $recipe_id, $automator_recipe_log_id );
}

/**
 * Closures were retired in 8.0.0 and their log tables are gone. Kept as a no-op with the standard deprecation
 * notice because Pro's activity-log purge calls it until its own 8.0.0 release, and a site may update Free first.
 * Removed in 8.1.
 *
 * @deprecated 8.0.0 Nothing to purge.
 *
 * @param int $recipe_id               Recipe id.
 * @param int $automator_recipe_log_id Recipe log id.
 *
 * @return void
 */
function automator_purge_closure_logs( $recipe_id, $automator_recipe_log_id ) {
	_deprecated_function( __FUNCTION__, '8.0.0' );
}

/**
 * Add UTM parameters to a given URL
 *
 * @param String $url URL
 * @param array $medium The value for utm_medium
 * @param array $content The value for utm_content
 *
 * @return String           URL with the UTM parameters
 */
function automator_utm_parameters( $url, $medium = '', $content = '' ) {
	// UTM Convention (in-plugin links): all lowercase, hyphenated.
	//   utm_source   = uncanny-automator (fixed below)
	//   utm_medium   = in-plugin (fixed below)
	//   utm_content  = $medium arg  — the UI location (e.g. settings, license-page)
	//   utm_campaign = $content arg — the feature/element (e.g. upgrade-to-pro, help-button)

	$default_utm_parameters = array(
		'source' => 'uncanny-automator',
	);

	try {
		// Parse the URL
		$url_parts = wp_parse_url( $url );

		// If URL doesn't have a query string.
		if ( isset( $url_parts['query'] ) ) {
			// Avoid 'Undefined index: query'
			parse_str( $url_parts['query'], $params );
		} else {
			$params = array();
		}

		// Add default parameters
		foreach ( $default_utm_parameters as $default_utm_parameter_key => $default_utm_parameter_value ) {
			$params[ 'utm_' . $default_utm_parameter_key ] = $default_utm_parameter_value;
		}

		// In-plugin links use a fixed medium; location -> utm_content, feature -> utm_campaign.
		$params['utm_medium'] = 'in-plugin';

		if ( ! empty( $medium ) ) {
			$params['utm_content'] = strtolower( str_replace( '_', '-', $medium ) );
		}

		if ( ! empty( $content ) ) {
			$params['utm_campaign'] = strtolower( str_replace( '_', '-', $content ) );
		}

		// Encode parameters
		$url_parts['query'] = http_build_query( $params );

		if ( function_exists( 'http_build_url' ) ) {
			// If the user has pecl_http
			$url = http_build_url( $url_parts );
		} else {
			$url_parts['path'] = ! empty( $url_parts['path'] ) ? $url_parts['path'] : '';

			$url = $url_parts['scheme'] . '://' . $url_parts['host'] . $url_parts['path'] . '?' . $url_parts['query'];
		}
	} catch ( \Exception $e ) { //phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
	}

	return $url;
}

/**
 * Check if automator pro is active or not.
 *
 * @return boolean True if automator pro is active. Otherwise false.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_pro_active() {

	// Check if automator pro is in list of active plugins.
	return defined( 'AUTOMATOR_PRO_PLUGIN_VERSION' );
}

/**
 * Check if the current admin request is an Automator page.
 *
 * Matches: settings, dashboard, logs, recipe list/editor, and form POSTs
 * from Automator settings (e.g. Connect/Disconnect buttons via admin-post.php).
 *
 * @since 7.2
 *
 * @return bool
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_admin_page() {

	// Nonce verification is intentionally skipped throughout this function.
	// This is a routing decision during plugin bootstrap (plugins_loaded), not a
	// data mutation. It runs before nonce infrastructure is fully available and
	// only determines whether to load all integrations vs demand-driven mode.

	// Page parameter (GET or POST): uncanny-automator-config, uncanny-automator-dashboard, etc.
	$page = automator_request_input( 'page' );

	if ( '' !== $page && 0 === strpos( $page, 'uncanny-automator' ) ) {
		return true;
	}

	// Recipe list or editor: post_type=uo-recipe.
	$post_type = automator_request_input( 'post_type' );

	if ( AUTOMATOR_POST_TYPE_RECIPE === $post_type ) {
		return true;
	}

	// Form submissions from Automator settings (Connect/Disconnect buttons).
	if ( '' !== automator_request_input( 'automator_action' ) ) {
		return true;
	}

	// Admin-post.php with Automator-prefixed action.
	$action = automator_request_input( 'action' );

	if ( '' !== $action && ( 0 === strpos( $action, 'automator' ) || 0 === strpos( $action, 'uap_' ) ) ) {
		return true;
	}

	return false;
}

/**
 * Check if the current request PATH (never the query string) contains a given
 * path segment.
 *
 * Matches the path of $_SERVER['REQUEST_URI'] first (covers pretty permalinks
 * and most plain permalink setups), then falls back to $_GET['rest_route'] for
 * servers where REQUEST_URI omits the query string (e.g. some Nginx/FastCGI
 * configs), where the REST route arrives as `?rest_route=/uap/v2/…`.
 *
 * The match is deliberately anchored to the request path: a free substring
 * match over the whole URI would let any request whose *query string* merely
 * contained a segment (`/?x=uap/v2`) trip the caller's expensive
 * full-integration load path — unauthenticated resource amplification.
 *
 * @since 7.2
 * @since 8.0.0 Anchored to the request path (was a whole-URI substring match).
 * @since 8.0.3 A `rest_route` that is not a string (`?rest_route[]=x`) is no route, instead of a fatal TypeError.
 *
 * @param string $segment The path segment to search for (e.g. 'uap/v2').
 *
 * @return bool
 */
function automator_request_contains( $segment ) {

	// urldecode BEFORE parsing so an encoded `?` (`%3F`) becomes a real query
	// delimiter and is dropped with the rest of the query string, closing the
	// `/%3Fx=uap%2Fv2` encoded-injection variant.
	$request_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( urldecode( $_SERVER['REQUEST_URI'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded first on purpose; the decoded value is unslashed and sanitized by the wrapping calls.
	$request_path = '' !== $request_uri ? (string) wp_parse_url( $request_uri, PHP_URL_PATH ) : '';

	// Segments are mid-path (`/wp-json/uap/v2/…`), so match WITHIN the path —
	// a prefix match on the full path would miss every real request.
	if ( '' !== $request_path && false !== strpos( $request_path, $segment ) ) {
		return true;
	}

	// Plain permalink fallback — the REST route rides as `?rest_route=/uap/v2/…`.
	// Anchor the segment to the START of the route (after a leading `/`) so a
	// crafted `?rest_route=/foo?x=uap/v2` can't sneak through a free substring.
	// `?rest_route[]=x` arrives as an array, which urldecode() refuses with a
	// TypeError on PHP 8. It names no route, and WordPress answers it with 400.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decoded first on purpose; the decoded value is unslashed and sanitized by the wrapping calls.
	$rest_route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? sanitize_text_field( wp_unslash( urldecode( $_GET['rest_route'] ) ) ) : '';
	$rest_route = ltrim( $rest_route, '/' );

	return '' !== $rest_route && 0 === strpos( $rest_route, $segment );
}

/**
 * Check if the current request is an Automator REST API request.
 *
 * Detects requests to /wp-json/uap/v2/ endpoints (e.g. integration-settings,
 * webhooks). REST_REQUEST constant is NOT available during plugin loading
 * (defined at parse_request), so we detect from the URI directly.
 *
 * @since 7.2
 *
 * @return bool
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_rest_request() {
	return automator_request_contains( AUTOMATOR_REST_API_END_POINT );
}

/**
 * Check if the current request is an MCP REST API request.
 *
 * @return bool
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_mcp_rest_request() {
	return automator_request_contains( 'automator/v1/mcp' );
}

/**
 * Check if pro license is valid
 *
 * @return bool
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_pro_license_valid() {
	if ( 'pro' === automator_license_manager()->get_type() ) {
		return true;
	}

	return false;
}


/**
 * automator_pro_older_than
 *
 * Returns true if Automator Pro is enabled and older than the $version
 *
 * @param mixed $version
 *
 * @return bool
 */
function automator_pro_older_than( $version ) {

	if ( defined( 'AUTOMATOR_PRO_PLUGIN_VERSION' ) ) {
		return version_compare( AUTOMATOR_PRO_PLUGIN_VERSION, $version, '<' );
	}

	return false;
}

/**
 * Clear all recipe activity
 *
 * @param $recipe_id
 *
 * @return void
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function clear_recipe_logs( $recipe_id ) {

	/**
	 * Fires before all logs for a recipe are cleared.
	 *
	 * This hook allows extensions (like Pro) to perform cleanup before the log data
	 * is removed, such as cancelling scheduled actions in Action Scheduler.
	 *
	 * @since 6.9
	 *
	 * @param int $recipe_id The recipe ID whose logs are being cleared.
	 */
	do_action( 'automator_before_recipe_logs_cleared', $recipe_id );

	Automator()->db->recipe->clear_activity_log_by_recipe_id( $recipe_id );
}


/**
 * Only identify and add tokens IF it's edit recipe page
 * @return bool
 */
function automator_do_identify_tokens() {

	// Allow override via constant
	if ( defined( 'AUTOMATOR_FORCE_EDIT_PAGE' ) && AUTOMATOR_FORCE_EDIT_PAGE ) {
		return true;
	}
	// If it's cron, do not identify tokens
	if ( defined( 'DOING_CRON' ) ) {
		return false;
	}

	$action = automator_request_input( 'action' );
	if ( in_array( $action, array( 'heartbeat', 'wp-remove-post-lock' ), true ) ) {
		// if it's heartbeat, post lock actions bail
		return false;
	}

	if ( ! Automator()->helpers->recipe->is_edit_page() && ! Automator()->helpers->recipe->is_valid_token_endpoint() ) {
		// If not automator edit page or rest call, bail
		return false;
	}

	return true;
}

/**
 * Method automator_sort_options
 *
 * @param array $a
 * @param array $b
 *
 * @return int
 */
function automator_sort_options( $a, $b ) {
	return strcmp( $a['text'], $b['text'] );
}

/**
 * automator_array_as_options
 *
 * Turns a value => text map into the builder's list of value and text pairs. A list already in that
 * form is returned as it is, and anything but an array gives an empty list.
 *
 * @param array $array_as_options
 *
 * @return array
 */
function automator_array_as_options( $array_as_options ) {

	// A filter that returned null, say: the builder takes an empty list, never null.
	if ( ! is_array( $array_as_options ) ) {
		return array();
	}

	// Wrapping pairs again would nest each pair inside the next one's text.
	$first = reset( $array_as_options );
	if ( is_array( $first ) && array_key_exists( 'value', $first ) ) {
		return $array_as_options;
	}

	$options = array();

	foreach ( $array_as_options as $value => $text ) {
		$options[] = array(
			'value' => $value,
			'text'  => $text,
		);
	}

	return $options;
}

// String oprtations fallback for old PHP versions.

if ( ! function_exists( 'str_starts_with' ) ) {
	/**
	 * @param $haystack
	 * @param $needle
	 *
	 * @return bool
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- PHP 8.0 polyfill for PHP 7.4.
	function str_starts_with( $haystack, $needle ) {
		return '' !== (string) $needle && strncmp( $haystack, $needle, strlen( $needle ) ) === 0;
	}
}

if ( ! function_exists( 'str_ends_with' ) ) {
	/**
	 * @param $haystack
	 * @param $needle
	 *
	 * @return bool
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- PHP 8.0 polyfill for PHP 7.4.
	function str_ends_with( $haystack, $needle ) {
		return '' !== $needle && substr( $haystack, - strlen( $needle ) ) === (string) $needle;
	}
}

if ( ! function_exists( 'str_contains' ) ) {
	/**
	 * @param $haystack
	 * @param $needle
	 *
	 * @return bool
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- PHP 8.0 polyfill for PHP 7.4.
	function str_contains( $haystack, $needle ) {
		return '' !== $needle && strpos( $haystack, $needle ) !== false;
	}
}

/**
 * Get the Automator_Options instance.
 *
 * Retrieves the existing instance of the Automator_Options class.
 *
 * @return Automator_Options
 */
function automator_options() {

	static $instance = null;

	if ( null === $instance ) {
		$instance = new Automator_Options();
	}

	return $instance;
}

/**
 * automator_get_option
 *
 * @param string $key
 * @param mixed $default_value
 *
 * @return mixed
 */
function automator_get_option( $key, $default_value = false, $force = false ) {
	return automator_options()->get_option( $key, $default_value, $force );
}

/**
 * Adds or updates an option in the uap_options table.
 *
 * @param string $key Name of the option.
 * @param mixed  $value Value of the option.
 * @param bool   $autoload Whether to autoload the option or not.
 * @param bool   $run_actions Whether to run do_action hooks or not.
 *
 * @return void
 */
function automator_add_option( $key, $value, $autoload = true, $run_actions = true ) {
	return automator_options()->add_option( $key, $value, $autoload, $run_actions );
}

/**
 * @param $key
 *
 * @return bool
 */
function automator_delete_option( $key ) {
	return automator_options()->delete_option( $key );
}

/**
 * Updates or adds an option in the uap_options table using upsert.
 *
 * @param string $option Name of the option.
 * @param mixed $value Value of the option.
 * @param bool $autoload Whether to autoload the option or not.
 *
 * @return bool True if the operation was successful, false otherwise.
 */
function automator_update_option( $option, $value, $autoload = true ) {
	return automator_options()->update_option( $option, $value, $autoload );
}

/**
 * Wrapper function for add_settings_error.
 *
 * Bails if add_settings_error function is not yet loaded. Prevents fatal error when adding an option too early.
 *
 * @param string $setting Slug title of the setting to which this error applies.
 * @param string $code Slug-name to identify the error. Used as part of 'id' attribute in HTML output.
 * @param string $message The formatted message text to display to the user (will be shown inside styled <div> and <p> tags).
 * @param string $type Message type, controls HTML class. Possible values include 'error', 'success', 'warning', 'info'. Default 'error'.
 *
 */
function automator_add_settings_error( $setting = '', $code = '', $message = '', $type = 'error' ) {

	if ( ! function_exists( 'add_settings_error' ) ) {
		return;
	}

	add_settings_error( $setting, $code, $message, $type );
}

/**
 * Store a flash message.
 *
 * @param string $key    Unique key for the message (e.g. integration slug).
 * @param string $message The message to show.
 * @param string $type    Type of message: 'error', 'success', 'warning', 'info'.
 * @param int    $ttl     Optional. Time-to-live in seconds. Default: 30.
 */
function automator_flash_message( string $key, string $message, string $type = 'error', int $ttl = 30 ): void {

	set_transient(
		"automator_flash_{$key}",
		array(
			'message' => $message,
			'type'    => $type,
		),
		$ttl
	);
}

/**
 * Display and auto-clear a flash message if it exists.
 *
 * @param string $key Unique key used when storing the message.
 *
 * @return array|false False if no message is found. Otherwise, an array with the message type and message.
 */
function automator_get_flash_message( string $key ) {

	$transient = get_transient( "automator_flash_{$key}" );

	if ( ! $transient ) {
		return false;
	}

	delete_transient( "automator_flash_{$key}" );

	$type    = esc_attr( $transient['type'] ?? 'info' );
	$message = wp_kses_post( $transient['message'] ?? '' );

	return array(
		'type'    => $type,
		'message' => $message,
	);
}

/**
 * Deletes all cache that are member of a specific cache group.
 *
 * @param string $group
 *
 * @return void
 */
function automator_cache_delete_group( $group = 'automator' ) {

	$purge_group = true;

	// LiteSpeed Cache
	if ( class_exists( '\LiteSpeed\Purge' ) && method_exists( '\LiteSpeed\Purge', 'purge_all' ) ) {
		// Purge all LS Cache & Object cache
		\LiteSpeed\Purge::purge_all( 'Called by Automator' );
		$purge_group = false; // Since all cache is already cleared
	}

	// W3 Total Cache
	if ( function_exists( 'w3tc_flush_all' ) ) {
		w3tc_flush_all();
		$purge_group = false; // Since all cache is already cleared
	}

	// WP Super Cache
	if ( function_exists( 'wp_cache_clear_cache' ) ) {
		wp_cache_clear_cache();
		$purge_group = false; // Since all cache is already cleared
	}

	// WP Rocket
	if ( function_exists( 'rocket_clean_domain' ) ) {
		rocket_clean_domain();
		$purge_group = false; // Since all cache is already cleared
	}

	// Nginx Cache (if applicable)
	if ( function_exists( 'nginx_cache_purge' ) ) {
		nginx_cache_purge();
		$purge_group = false; // Since all cache is already cleared
	}

	// Redis Cache
	if ( class_exists( 'RedisObjectCache' ) && method_exists( 'RedisObjectCache', 'flush' ) ) {
		RedisObjectCache::flush();
		$purge_group = false; // Since all cache is already cleared
	}

	if ( function_exists( 'wp_cache_flush_group' ) && $purge_group ) {
		wp_cache_flush_group( $group );
	}

	/** @type WP_Object_Cache $wp_object_cache */
	global $wp_object_cache;

	$cache = $wp_object_cache->cache ?? array();

	if ( isset( $cache[ $group ] ) ) {
		unset( $cache[ $group ] );
		$wp_object_cache->cache = $cache;
	}

	// Clear Cloudflare Cache
	automator_clear_cloudflare_cache();

	// Clear Fastly Cache
	automator_clear_fastly_cache();
}

/**
 * @return bool
 */
function automator_clear_cloudflare_cache() {

	// Check if the Cloudflare plugin is active and the purge_cache method exists
	if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) && class_exists( 'CF\WordPress\Hooks' ) ) {
		( new \CF\WordPress\Hooks() )->purgeCacheEverything();

		return true;
	}

	$email   = AUTOMATOR_CLOUDFLARE_EMAIL;
	$api_key = AUTOMATOR_CLOUDFLARE_API_KEY;
	$zone_id = AUTOMATOR_CLOUDFLARE_ZONE_ID;

	if ( empty( $email ) || empty( $api_key ) || empty( $zone_id ) ) {
		return false;
	}

	$url = 'https://api.cloudflare.com/client/v4/zones/' . $zone_id . '/purge_cache';

	$body = wp_json_encode( array( 'purge_everything' => true ) );

	$response = wp_remote_post(
		$url,
		array(
			'method'  => 'POST',
			'headers' => array(
				'Content-Type' => 'application/json',
				'X-Auth-Email' => $email,
				'X-Auth-Key'   => $api_key,
			),
			'body'    => $body,
		)
	);

	if ( is_wp_error( $response ) ) {
		return false;
	}

	return true;
}

/**
 * @return bool
 */
function automator_clear_fastly_cache() {
	$api_key    = AUTOMATOR_FASTLY_API_KEY;
	$service_id = AUTOMATOR_FASTLY_SERVICE_ID;

	if ( empty( $api_key ) || empty( $service_id ) ) {
		return false;
	}

	$url = 'https://api.fastly.com/service/' . $service_id . '/purge_all';

	$response = wp_remote_post(
		$url,
		array(
			'method'  => 'POST',
			'headers' => array(
				'Fastly-Key' => $api_key,
				'Accept'     => 'application/json',
			),
		)
	);

	if ( is_wp_error( $response ) ) {
		return false;
	}

	return true;
}

/**
 * Get allowed file attachments for email.
 *
 * @return string[]
 */
function automator_get_allowed_attachment_ext() {

	return apply_filters( 'automator_get_allowed_attachment_ext', Extension_Support::$common_file_extensions );
}

/**
 * Checks whether a URL resolves to a private or reserved IP address.
 *
 * Blocks every IPv4 and IPv6 range that is not public (Non_Public_Ranges):
 * private, loopback, link-local (e.g. 169.254.169.254), carrier-grade NAT
 * (e.g. 100.100.100.200), multicast, documentation, benchmarking and reserved,
 * to prevent SSRF attacks.
 *
 * Known limitation — DNS rebinding / TOCTOU race:
 * The hostname is resolved once here via gethostbyname(). The actual HTTP
 * request happens later and uses the OS resolver again, so a low-TTL DNS
 * record could change between check and request (DNS rebinding). This is a
 * fundamental limitation of PHP-level SSRF protection without a custom DNS
 * resolver. Mitigations already in place that reduce the practical window:
 *  - Every request paired with this check must follow no redirect, or check
 *    each hop with Redirect_Hop_Check, so a public host cannot redirect to a
 *    private address after passing the check. Use automator_remote_get_ssrf_safe()
 *    for GET requests — it enforces both.
 *  - The REST endpoint requires manage_options (Administrator), narrowing who
 *    can trigger the race.
 * Full protection would require resolving the IP once and connecting by IP,
 * which is not supported by the WordPress HTTP API.
 *
 * @param string $url
 *
 * @return bool True if private/reserved (block it), false if safe to request.
 */
function automator_resolves_to_private_ip( $url ) {

	// The one list of ranges that are not public, IPv4 and IPv6: PHP's private and reserved
	// flags let carrier-grade NAT, multicast, benchmarking and the documentation ranges through.
	return Non_Public_Ranges::url_resolves_into( (string) $url );
}

/**
 * SSRF-safe wrapper around wp_remote_get() for user-configurable URLs.
 *
 * Use this instead of a bare wp_remote_get() wherever the URL originates from
 * recipe configuration or other user input. It refuses any URL that resolves
 * to a private or reserved IP address (see automator_resolves_to_private_ip()).
 *
 * Redirects ARE followed — feeds commonly sit behind a CDN/http->https/shortlink
 * rewrite — but every hop is checked before it is fetched, with
 * Redirect_Hop_Check::refuses(), the check every redirect Automator follows gets.
 * Redirects are followed manually (with 'redirection' => 0 on each
 * request) rather than delegated to the HTTP transport because WordPress's own
 * reject_unsafe_urls / wp_http_validate_url() does NOT block link-local
 * (169.254.169.254 cloud metadata) or other reserved ranges, so a redirect chain
 * would otherwise bypass the guard on hops after the first.
 *
 * @param string $url  The URL to fetch.
 * @param array  $args Optional wp_remote_get() arguments. Any 'redirection' value
 *                     is treated as the maximum number of redirect hops to follow;
 *                     the underlying requests always use 0 so each hop can be
 *                     validated individually. Defaults to 1 — enough for the common
 *                     http->https upgrade or a shortlink, while keeping the redirect
 *                     attack surface minimal. Pass a higher value for a feed that
 *                     genuinely chains redirects.
 *
 * @return array|WP_Error The response array, or WP_Error if a hop is blocked, the
 *                        redirect limit is exceeded, or the request fails.
 *
 * @since 7.3.2
 */
function automator_remote_get_ssrf_safe( $url, $args = array() ) {

	$max_redirects = isset( $args['redirection'] ) ? absint( $args['redirection'] ) : 1;
	// Validate every hop ourselves — never let the transport follow redirects.
	$args['redirection'] = 0;

	$current_url = $url;

	for ( $hop = 0; $hop <= $max_redirects; $hop++ ) {

		// The URL given, then each redirect hop with the check every redirect gets.
		$refused = 0 === $hop
			? automator_resolves_to_private_ip( $current_url )
			: Redirect_Hop_Check::refuses( $current_url );

		if ( $refused ) {
			return new WP_Error(
				'automator_ssrf_blocked',
				esc_html__( 'The URL resolves to a private or reserved IP address and cannot be used.', 'uncanny-automator' )
			);
		}

		$response = wp_remote_get( $current_url, $args );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$status_code = wp_remote_retrieve_response_code( $response );

		// Not a redirect (or a 3xx with no Location) — this is the final response.
		if ( $status_code < 300 || $status_code >= 400 ) {
			return $response;
		}

		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( empty( $location ) ) {
			return $response;
		}

		// Resolve relative Location headers against the URL that issued them,
		// then loop to re-validate the next hop before fetching it.
		$current_url = WP_Http::make_absolute_url( $location, $current_url );
	}

	return new WP_Error(
		'automator_too_many_redirects',
		esc_html__( 'The URL exceeded the maximum number of redirects allowed.', 'uncanny-automator' )
	);
}

/**
 * @param $input
 *
 * @return array
 */
function automator_array_filter_recursive( $input ) {
	foreach ( $input as &$value ) {
		if ( is_array( $value ) ) {
			$value = automator_array_filter_recursive( $value );
		}
	}

	return array_filter(
		$input,
		function ( $value ) {
			return ! ( is_string( $value ) && empty( trim( $value ) ) );
		}
	);
}

/**
 * array_merge with recursion to merge sub-array keys and values
 *
 * @param array $array1
 * @param array $array2
 *
 * @return array
 * @since 5.10
 */
function automator_array_merge( array &$array1, array &$array2 ) {
	$merged = $array1;

	foreach ( $array2 as $key => &$value ) {
		if ( is_array( $value ) && isset( $merged[ $key ] ) && is_array( $merged[ $key ] ) ) {
			$merged[ $key ] = automator_array_merge( $merged[ $key ], $value );
		} else {
			$merged[ $key ] = $value;
		}
	}

	return $merged;
}


if ( ! function_exists( 'is_iterable' ) ) {
	/**
	 * Add is_iterable function for PHP < 7.1
	 *
	 * @param $var
	 *
	 * @return bool
	 */
	function is_iterable( $iterable_var ) {
		return is_array( $iterable_var ) || $iterable_var instanceof Traversable;
	}
}

/**
 * Detects if we're running Automator's unit tests
 * This function uses multiple specific checks to ensure we're only detecting
 * Automator's own test environment and not conflicting with other plugins
 *
 * @return bool
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function is_automator_running_unit_tests() {

	// Primary check - explicit environment variable (set in CI and local)
	if ( isset( $_ENV['DOING_AUTOMATOR_TEST'] ) || defined( 'DOING_AUTOMATOR_TEST' ) ) {
		return true;
	}

	// Only proceed if we can confirm we're in Automator's directory context
	if ( ! defined( 'UA_ABSPATH' ) ) {
		return false;
	}

	// Secondary check - Multiple Automator-specific indicators must be present
	$automator_indicators = 0;

	// Check 1: Automator-specific test class exists
	if ( class_exists( '\\AutomatorTestCase' ) ) {
		$automator_indicators++;
	}

	// Check 2: WpunitTester exists (less specific, but adds confidence)
	if ( class_exists( '\\WpunitTester' ) ) {
		$automator_indicators++;
	}

	// Check 3: Automator's specific test configuration exists
	$test_config = UA_ABSPATH . '/tests/wpunit.suite.yml';
	if ( file_exists( $test_config ) ) {
		$automator_indicators++;

		// Additional validation - ensure config is specifically for Automator
		$config_content = file_get_contents( $test_config ); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false !== strpos( $config_content, 'uncanny-automator/uncanny-automator.php' ) ) {
			$automator_indicators++;
		}
	}

	// Check 4: We're running from within Automator's directory structure
	$current_file = __FILE__;
	if ( false !== strpos( $current_file, 'uncanny-automator' ) ) {
		$automator_indicators++;
	}

	// Check 5: PHPUnit with Automator's composer.json
	if ( defined( 'PHPUNIT_COMPOSER_INSTALL' ) ) {
		$composer_file = UA_ABSPATH . '/composer.json';
		if ( file_exists( $composer_file ) ) {
			$composer_content = file_get_contents( $composer_file ); //phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false !== strpos( $composer_content, 'uncanny-automator' ) ) {
				$automator_indicators++;
			}
		}
	}

	// Require at least 3 indicators to be confident this is Automator's test environment
	// This significantly reduces the chance of false positives with other plugins
	return 3 <= $automator_indicators;
}

/**
 * Returns the Automator tables.
 *
 * @return array
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Public function, kept for compatibility.
function get_automator_tables() {
	return DB_Tables::get_automator_tables();
}

/**
 * Get the required capability for core Automator operations.
 *
 * This capability is used for general operations like viewing/editing recipes,
 * accessing admin pages, viewing logs, and basic recipe management.
 *
 * Example usage:
 * - Admin menu access
 * - Recipe post type capabilities
 * - Viewing logs
 * - Basic REST endpoints
 * - Recipe builder operations
 *
 * @since 6.9
 * @return string The capability required. Defaults to 'manage_options'.
 */
function automator_get_capability() {
	return apply_filters( 'automator_capability', 'manage_options' );
}

/**
 * Get the required capability for sensitive administrative operations.
 *
 * This capability is used for sensitive operations that require higher privileges,
 * such as plugin settings, integration credentials, import/export, and system tools.
 *
 * Example usage:
 * - Plugin settings and configuration
 * - Integration OAuth/API credentials
 * - Import/Export recipes
 * - Debug tools and system information
 * - License management
 * - Database cleanup operations
 *
 * @since 6.9
 * @return string The capability required. Defaults to 'manage_options'.
 */
function automator_get_admin_capability() {
	return apply_filters( 'automator_admin_capability', 'manage_options' );
}

/**
 * Whether a user can manage the site (`manage_options`).
 *
 * Integrations that match a user from submitted data (a typed email or login)
 * never bind an administrator to a recipe run; the user selector refuses
 * administrators the same way. The check lives here so it changes in one place.
 *
 * @since 7.6.2
 *
 * @param int|\WP_User|false|null $user The matched user, or 0/false when none matched.
 *
 * @return bool
 */
function automator_is_admin_user( $user ) {
	return user_can( $user, 'manage_options' );
}

/**
 * Whether a user matched from submitted data (a typed email) may be bound to a recipe run.
 *
 * Returns false only for an administrator other than the logged-in user. The
 * logged-in user is bound by default anyway, and this lets a site owner test a
 * recipe as themselves, while an email someone else typed still never reaches
 * an administrator.
 *
 * @since 7.6.2
 *
 * @param int|\WP_User|false|null $user The matched user, or 0/false when none matched.
 *
 * @return bool
 */
function automator_can_bind_user( $user ) {

	if ( ! automator_is_admin_user( $user ) ) {
		return true;
	}

	$user_id = $user instanceof WP_User ? $user->ID : (int) $user;

	return 0 !== $user_id && get_current_user_id() === $user_id;
}

/**
 * Query posts and return value/text options array.
 *
 * Replacement for Automator()->helpers->recipe->options->wp_query().
 *
 * @param array $params {
 *     Optional. Query parameters.
 *
 *     @type string       $post_type      Post type. Default 'page'.
 *     @type string|array $post_status    Post status. Default 'publish'.
 *     @type int          $posts_per_page Number of posts. Default 999.
 *     @type string       $orderby        Order by field. Default 'title'.
 *     @type string       $order          Sort order. Default 'ASC'.
 *     @type int|null     $post_parent    Parent post ID. Default null.
 *     @type array        $meta_query     Meta query array. Default empty.
 *     @type bool         $include_any    Prepend "Any" sentinel. Default false.
 *     @type string|null  $any_label      Custom "Any" label. Default null.
 *     @type bool         $include_all    Prepend "All" sentinel. Default false.
 *     @type string|null  $all_label      Custom "All" label. Default null.
 * }
 * @param string $format 'modern' returns [ 'value' => string, 'text' => string ] arrays.
 *                       'legacy' returns id => title associative array.
 *
 * @return array
 *
 * @since 7.2
 */
// phpcs:ignore Uncanny_Automator.Commenting.FunctionCommentAutoFix.MissingFunctionComment -- docblock exists but exceeds sniff's 100-token lookback.
function automator_wp_query( array $params = array(), string $format = 'modern' ) {
	static $instance = null;

	if ( null === $instance ) {
		$instance = new \Uncanny_Automator\Automator_WP_Query();
	}

	return $instance->post_options( $params, $format );
}
