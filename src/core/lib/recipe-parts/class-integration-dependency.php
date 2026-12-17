<?php

namespace Uncanny_Automator;

/**
 * A legacy integration's plugin dependency, as data.
 *
 * A legacy integration (src/integrations/{folder}/add-*-integration.php) declares what its
 * plugin needs with a static dependency(), and its plugin_active() answers from it. The
 * build writes every declaration to vendor/composer/autoload_integration_dependencies.php,
 * so the loader can tell an inactive plugin without including the integration's file.
 *
 * - built_in(): no plugin needed (Webhooks, Zapier); always met.
 * - any_of( ... ): met when one alternative holds; an alternative holds when every check in
 *   it does. Checks: 'class' (class_exists), 'function' (function_exists), 'constant'
 *   (defined), 'plugin' (in the site's active_plugins option) and 'network_plugin'
 *   (is_plugin_active(): the site's active plugins or the network's).
 * - runtime(): the check runs plugin code or has side effects, so only the integration's
 *   own plugin_active() can answer, by loading it.
 *
 * @since 8.3.0
 */
final class Integration_Dependency {

	/**
	 * Kinds of dependency.
	 */
	const BUILT_IN = 'built_in';
	const ANY_OF   = 'any_of';
	const RUNTIME  = 'runtime';

	/**
	 * The checks an alternative can hold.
	 */
	const CHECKS = array( 'class', 'function', 'constant', 'plugin', 'network_plugin' );

	/**
	 * @var string One of the kinds.
	 */
	private $kind;

	/**
	 * @var array<int, array<string, string>> The alternatives of an any_of dependency.
	 */
	private $alternatives;

	/**
	 * @param string $kind         The kind.
	 * @param array  $alternatives The alternatives of an any_of dependency.
	 */
	private function __construct( $kind, array $alternatives = array() ) {
		$this->kind         = $kind;
		$this->alternatives = $alternatives;
	}

	/**
	 * An integration that needs no plugin.
	 *
	 * @return self
	 */
	public static function built_in() {
		return new self( self::BUILT_IN );
	}

	/**
	 * An integration only its own plugin_active() can answer for.
	 *
	 * @return self
	 */
	public static function runtime() {
		return new self( self::RUNTIME );
	}

	/**
	 * An integration whose plugin is active when one alternative holds.
	 *
	 * @param array<string, string> ...$alternatives Each one check => name, every check must hold.
	 *
	 * @return self
	 *
	 * @throws \InvalidArgumentException When an alternative is empty or holds a check this class does not know.
	 */
	public static function any_of( array ...$alternatives ) {

		if ( empty( $alternatives ) || null === self::valid_alternatives( $alternatives ) ) {
			throw new \InvalidArgumentException( 'Each alternative needs at least one check: class, function, constant, plugin or network_plugin, each naming a non-empty string.' );
		}

		return new self( self::ANY_OF, array_values( $alternatives ) );
	}

	/**
	 * A dependency read back from to_array().
	 *
	 * @param mixed $data The stored dependency.
	 *
	 * @return self|null Null when the data is not a dependency this class understands.
	 */
	public static function from_array( $data ) {

		$kind = is_array( $data ) && isset( $data['kind'] ) ? $data['kind'] : null;

		if ( self::BUILT_IN === $kind || self::RUNTIME === $kind ) {
			return new self( $kind );
		}

		if ( self::ANY_OF !== $kind || empty( $data['any_of'] ) || ! is_array( $data['any_of'] ) ) {
			return null;
		}

		$alternatives = self::valid_alternatives( $data['any_of'] );

		return null === $alternatives ? null : new self( self::ANY_OF, $alternatives );
	}

	/**
	 * The dependency as data, in the shape from_array() reads.
	 *
	 * @return array
	 */
	public function to_array() {

		if ( self::ANY_OF !== $this->kind ) {
			return array( 'kind' => $this->kind );
		}

		return array(
			'kind'   => self::ANY_OF,
			'any_of' => $this->alternatives,
		);
	}

	/**
	 * Whether is_met() can answer without loading the integration.
	 *
	 * @return bool
	 */
	public function is_decided_without_loading() {
		return self::RUNTIME !== $this->kind;
	}

	/**
	 * Whether the integration's plugin is active.
	 *
	 * Asks exactly what the integration's plugin_active() asked before it declared its
	 * dependency: class_exists() runs autoloaders, as it did.
	 *
	 * @return bool
	 *
	 * @throws \LogicException For a runtime dependency, which only the integration can answer.
	 */
	public function is_met() {

		if ( self::BUILT_IN === $this->kind ) {
			return true;
		}

		if ( self::RUNTIME === $this->kind ) {
			throw new \LogicException( 'A runtime dependency is answered by the integration\'s own plugin_active().' );
		}

		foreach ( $this->alternatives as $alternative ) {
			if ( $this->holds( $alternative ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether every check of one alternative holds.
	 *
	 * @param array<string, string> $alternative Check => name.
	 *
	 * @return bool
	 */
	private function holds( array $alternative ) {

		foreach ( $alternative as $check => $name ) {
			if ( ! $this->check( $check, $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * One check.
	 *
	 * @param string $check The check.
	 * @param string $name  What it names.
	 *
	 * @return bool
	 */
	private function check( $check, $name ) {

		switch ( $check ) {
			case 'class':
				return class_exists( $name );
			case 'function':
				return function_exists( $name );
			case 'constant':
				return defined( $name );
			case 'plugin':
				return in_array( $name, (array) get_option( 'active_plugins', array() ), true );
			default: // network_plugin.
				if ( ! function_exists( 'is_plugin_active' ) ) {
					include_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				return is_plugin_active( $name );
		}
	}

	/**
	 * Alternatives this class understands, or null.
	 *
	 * @param array $alternatives The alternatives.
	 *
	 * @return array<int, array<string, string>>|null
	 */
	private static function valid_alternatives( array $alternatives ) {

		foreach ( $alternatives as $alternative ) {

			if ( ! is_array( $alternative ) || empty( $alternative ) ) {
				return null;
			}

			foreach ( $alternative as $check => $name ) {
				if ( ! in_array( $check, self::CHECKS, true ) || ! is_string( $name ) || '' === $name ) {
					return null;
				}
			}
		}

		return array_values( $alternatives );
	}
}
