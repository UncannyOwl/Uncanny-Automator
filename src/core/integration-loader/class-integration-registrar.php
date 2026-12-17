<?php
/**
 * Integration Registrar
 *
 * Instantiates legacy add-*-integration.php files, checks plugin_active() on each,
 * and builds the active_directories map.
 *
 * @package Uncanny_Automator\Integration_Loader
 * @since   7.2
 */

namespace Uncanny_Automator\Integration_Loader;

use Uncanny_Automator\Integration_Dependency;
use Uncanny_Automator\Recipe_Manifest;
use Uncanny_Automator\Set_Up_Automator;
use Uncanny_Automator\Utilities;

/**
 * Class Integration_Registrar
 *
 * Single responsibility: iterate add-*-integration.php files, instantiate their classes,
 * run plugin_active() checks, and register active integrations.
 */
class Integration_Registrar {

	/**
	 * Class name resolver.
	 *
	 * @var Class_Resolver
	 */
	private $resolver;

	/**
	 * Error handler for loading failures.
	 *
	 * @var Load_Error_Handler
	 */
	private $error_handler;

	/**
	 * Successfully loaded integration instances, indexed by directory name.
	 *
	 * @var array<string, object>
	 */
	private $active_directories = array();

	/**
	 * Subdirectories to include per integration (e.g. 'actions', 'helpers').
	 *
	 * @var array<string, string[]>
	 */
	private $directories_to_include = array();

	/**
	 * Each legacy integration's plugin dependency, by folder (Integration_Dependency::to_array()).
	 *
	 * @since 8.3.0
	 *
	 * @var array<string, array>|null Null until read from the generated file.
	 */
	private $dependencies;

	/**
	 * Main files left unloaded because their plugin is not active, by folder.
	 *
	 * @since 8.3.0
	 *
	 * @var array<string, string>
	 */
	private $skipped = array();

	/**
	 * Filters through which a third party decides per integration instance; while any has
	 * a callback, every main file is built, as before.
	 *
	 * @since 8.3.0
	 */
	const DECIDING_FILTERS = array( 'automator_maybe_integration_active', 'automator_integrations_class_name', 'automator_all_integrations' );

	/**
	 * Integration_Registrar constructor.
	 *
	 * @param Class_Resolver     $resolver      Class name resolver.
	 * @param Load_Error_Handler $error_handler Error handler.
	 * @param array|null         $dependencies  Plugin dependencies by folder; null reads
	 *                                          vendor/composer/autoload_integration_dependencies.php.
	 */
	public function __construct( Class_Resolver $resolver, Load_Error_Handler $error_handler, ?array $dependencies = null ) {
		$this->resolver      = $resolver;
		$this->error_handler = $error_handler;
		$this->dependencies  = $dependencies;
	}

	/**
	 * Process all legacy add-*-integration.php files and register active integrations.
	 *
	 * @return void
	 */
	public function register_integrations() {

		if ( ! Set_Up_Automator::$auto_loaded_directories ) {
			return;
		}

		$skips_inactive = $this->skips_inactive();

		foreach ( Set_Up_Automator::$auto_loaded_directories as $directory ) {
			$this->register_directory( basename( $directory ), $skips_inactive );
		}

		if ( ! empty( $this->skipped ) ) {
			Automator()->defer_inactive_integrations( array( $this, 'register_skipped' ) );
		}

		$this->active_directories = apply_filters( 'automator_active_integration_directories', $this->active_directories );
		Automator()->cache->set( 'automator_active_integrations', $this->active_directories );
	}

	/**
	 * Load, build and register the legacy integration in one directory.
	 *
	 * Every step here runs the integration's own code: resolving its class (which can run
	 * its autoloader), including its main file, building it, reading its name and icon,
	 * asking whether its plugin is active, and registering it. All of them run inside one
	 * guard. A failure in any step, a parse error or a refused registration
	 * (Automator_Registration's 1001/1002/1003) included, is recorded for the load-errors
	 * notice and skips this integration only; the loop goes on to the next one.
	 *
	 * A main file whose plugin is not active, by its declared dependency, is not loaded:
	 * it is kept for register_skipped(), which a request that lists integrations runs.
	 *
	 * @since 8.0.0
	 * @since 8.3.0 Leaves an inactive plugin's main file unloaded.
	 *
	 * @param string $dir_name       Directory name.
	 * @param bool   $skips_inactive Whether an inactive plugin's main file may stay unloaded.
	 *
	 * @return void
	 */
	private function register_directory( $dir_name, $skips_inactive = false ) {

		$file = $this->get_main_file( $dir_name );

		if ( null === $file ) {
			return;
		}

		// The record names the main file until its class is resolved.
		$class = basename( $file, '.php' );

		try {
			// Checking the dependency can run a plugin's autoloader, so it fails this integration only.
			if ( $skips_inactive && $this->is_known_inactive( $dir_name ) ) {
				$this->skipped[ $dir_name ] = $file;
				return;
			}

			$class = $this->resolve_class( $file, $dir_name );
			$this->register_integration( $class, $dir_name, $file );
		} catch ( \Throwable $e ) {
			$this->error_handler->handle( $class, $e );
		}
	}

	/**
	 * Build the integrations whose main file register_integrations() left unloaded, so
	 * the catalog lists their name and icon. They stay inactive. Runs once: a second call
	 * finds nothing left.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public function register_skipped() {

		$skipped       = $this->skipped;
		$this->skipped = array();

		foreach ( $skipped as $dir_name => $file ) {

			$class = basename( $file, '.php' );

			try {
				$class = $this->resolve_class( $file, $dir_name );

				if ( false !== Utilities::get_class_instance( $class ) ) {
					continue;
				}

				include_once $file;

				$this->store_integration_metadata( new $class(), $class );
			} catch ( \Throwable $e ) {
				$this->error_handler->handle( $class, $e );
			}
		}
	}

	/**
	 * Whether a main file may stay unloaded when its plugin is inactive on this request.
	 *
	 * Not when the request loads every integration, nor while a third party decides
	 * per instance through one of DECIDING_FILTERS.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	private function skips_inactive() {

		if ( Recipe_Manifest::get_instance()->should_load_all() ) {
			return false;
		}

		foreach ( self::DECIDING_FILTERS as $hook ) {
			if ( has_filter( $hook ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a folder's declared dependency says its plugin is not active.
	 *
	 * A folder with no declaration, one only its own code answers (runtime), or data this
	 * version cannot read is not known inactive: it loads as before.
	 *
	 * @since 8.3.0
	 *
	 * @param string $dir_name Directory name.
	 *
	 * @return bool
	 */
	private function is_known_inactive( $dir_name ) {

		$dependencies = $this->dependencies();
		$dependency   = isset( $dependencies[ $dir_name ] ) ? Integration_Dependency::from_array( $dependencies[ $dir_name ] ) : null;

		return null !== $dependency && $dependency->is_decided_without_loading() && ! $dependency->is_met();
	}

	/**
	 * The plugin dependencies by folder, read once from the generated file.
	 *
	 * @since 8.3.0
	 *
	 * @return array<string, array>
	 */
	private function dependencies() {

		if ( null === $this->dependencies ) {
			$file               = UA_ABSPATH . 'vendor/composer/autoload_integration_dependencies.php';
			$dependencies       = is_file( $file ) ? include $file : array();
			$this->dependencies = is_array( $dependencies ) ? $dependencies : array();
		}

		return $this->dependencies;
	}

	/**
	 * The fully qualified class name of a directory's main file.
	 *
	 * @since 8.0.0
	 *
	 * @param string $file     The main file path.
	 * @param string $dir_name The directory name.
	 *
	 * @return string
	 */
	private function resolve_class( $file, $dir_name ) {
		return apply_filters(
			'automator_integrations_class_name',
			$this->resolver->resolve( $file, false, $dir_name ),
			$file
		);
	}

	/**
	 * Build an integration from its main file and register it when its plugin is active.
	 *
	 * Inactive integrations only give the catalog their name and icon. An integration
	 * already built on this request is left as it is.
	 *
	 * @since 8.0.0
	 *
	 * @param string $class_name The FQCN.
	 * @param string $dir_name   The directory name.
	 * @param string $file       The main file path.
	 *
	 * @return void
	 */
	private function register_integration( $class_name, $dir_name, $file ) {

		if ( false !== Utilities::get_class_instance( $class_name ) ) {
			return;
		}

		include_once $file;

		$instance = new $class_name();

		$this->store_integration_metadata( $instance, $class_name );

		if ( ! $this->is_integration_active( $instance, $class_name ) ) {
			return;
		}

		$this->activate_integration( $instance, $class_name, $dir_name, $file );
	}

	/**
	 * Get the main add-*-integration.php file for a directory.
	 *
	 * @param string $dir_name Directory name.
	 *
	 * @return string|null File path or null if not available.
	 */
	private function get_main_file( $dir_name ) {

		if ( ! isset( Set_Up_Automator::$all_integrations[ $dir_name ]['main'] ) ) {
			return null;
		}

		$file = Set_Up_Automator::$all_integrations[ $dir_name ]['main'];

		if ( is_array( $file ) || ! file_exists( $file ) ) {
			return null;
		}

		return $file;
	}

	/**
	 * Store integration name and icon for the catalog (active or not).
	 *
	 * @param object $instance The integration instance.
	 * @param string $class    The FQCN.
	 *
	 * @return void
	 */
	private function store_integration_metadata( $instance, $class ) {

		$integration_code = $this->get_integration_code( $instance, $class );
		$integration_name = method_exists( $instance, 'get_name' ) ? $instance->get_name() : '';
		$integration_icon = method_exists( $instance, 'get_integration_icon' ) ? $instance->get_integration_icon() : '';

		if ( empty( $integration_icon ) || empty( $integration_name ) ) {
			return;
		}

		Automator()->set_all_integrations(
			$integration_code,
			array(
				'name'     => $integration_name,
				'icon_svg' => $integration_icon,
			)
		);
	}

	/**
	 * Check if the integration's underlying plugin is active.
	 *
	 * @param object $instance The integration instance.
	 * @param string $class    The FQCN.
	 *
	 * @return bool
	 */
	private function is_integration_active( $instance, $class ) {

		$integration_code = $this->get_integration_code( $instance, $class );

		$active = method_exists( $instance, 'get_integration' )
			? $instance->plugin_active()
			: $instance->plugin_active( 0, $integration_code );

		return true === apply_filters( 'automator_maybe_integration_active', $active, $integration_code );
	}

	/**
	 * Register an active integration — legacy callbacks, directory mapping, system registration.
	 *
	 * Every call into the integration runs before anything is marked active, so an
	 * integration whose registration is refused, or that fails, leaves no trace here.
	 *
	 * @param object $instance The integration instance.
	 * @param string $class    The FQCN.
	 * @param string $dir_name The directory name.
	 * @param string $file     The main file path.
	 *
	 * @return void
	 */
	private function activate_integration( $instance, $class, $dir_name, $file ) {

		$integration_code = $this->get_integration_code( $instance, $class );

		if ( method_exists( $instance, 'add_integration_func' ) ) {
			$instance->add_integration_func();
		}

		if ( method_exists( $instance, 'add_integration' ) ) {
			$instance->add_integration( $instance->get_integration(), array( $instance->get_name(), $instance->get_icon() ) );
		}

		$directories = $this->declared_directories( $instance, $file );

		Set_Up_Automator::set_active_integration_code( $integration_code );

		$this->active_directories[ $dir_name ] = $instance;

		foreach ( $directories as $dir ) {
			$this->directories_to_include[ $dir_name ][] = basename( $dir );
		}

		Utilities::add_class_instance( $class, $instance );
	}

	/**
	 * The subdirectories an integration declares for its parts.
	 *
	 * @param object $instance The integration instance.
	 * @param string $file     The main file path.
	 *
	 * @return array The directories as the integration returned them; empty when it declares none.
	 */
	private function declared_directories( $instance, $file ) {

		if ( ! method_exists( $instance, 'add_integration_directory_func' ) ) {
			return array();
		}

		$directories = $instance->add_integration_directory_func( array(), $file );

		return empty( $directories ) ? array() : $directories;
	}

	/**
	 * Extract the integration code from an instance.
	 *
	 * @param object $instance The integration instance.
	 * @param string $class    The FQCN.
	 *
	 * @return string
	 */
	private function get_integration_code( $instance, $class ) {
		if ( method_exists( $instance, 'get_integration' ) ) {
			return (string) $instance->get_integration();
		}

		return property_exists( $class, 'integration' ) ? (string) $class::$integration : '';
	}

	/**
	 * Get the active directories map.
	 *
	 * @return array<string, object>
	 */
	public function get_active_directories() {
		return $this->active_directories;
	}

	/**
	 * Set the active directories map.
	 *
	 * Used by Pro's finalize_directory_merge() to update active directories
	 * after merging Pro-only types.
	 *
	 * @param array<string, object> $directories Directory name → integration instance.
	 *
	 * @return void
	 */
	public function set_active_directories( $directories ) {
		$this->active_directories = $directories;
	}

	/**
	 * Get the directories_to_include map.
	 *
	 * @return array<string, string[]>
	 */
	public function get_directories_to_include() {
		return $this->directories_to_include;
	}

	/**
	 * Set the directories_to_include map.
	 *
	 * Used by Pro's finalize_directory_merge() to add Pro-contributed types.
	 *
	 * @param array<string, string[]> $directories Directory name → subdirectory names.
	 *
	 * @return void
	 */
	public function set_directories_to_include( $directories ) {
		$this->directories_to_include = $directories;
	}
}
