<?php
/**
 * How a trigger or an action is known in a request: by its code.
 *
 * @package Uncanny_Automator\Recipe
 */

namespace Uncanny_Automator\Recipe;

/**
 * Item_Code_Identity
 *
 * Used by the Action and Trigger bases; each base keeps its own list, so an action and a trigger may
 * share a code.
 *
 * - An ordinary class (every class today) is known by its class name: the first object of a class
 *   sets up and registers, a later object of that class sets up nothing and registers nothing.
 * - A class that answers true from stands_for_many_codes() is known by its code. It is built only
 *   through for_code(), once per code: a second for_code() of a code returns the first object. After
 *   setup, the base checks that the object set the code it was built for; if not, it registers
 *   nothing, so a shared class can never register under a code it was not given.
 *
 * The lists are static properties of the base, not function statics: on PHP 7.4 a function static in
 * an inherited method is separate for each child class, on PHP 8.1+ it is shared. Only a property
 * gives one list for every class on every PHP version, which a code key needs.
 *
 * @since 8.3.0
 */
trait Item_Code_Identity {

	/**
	 * The identities built in this request: 'class:<class>' or 'code:<code>'.
	 *
	 * @var array<string, true>
	 */
	private static $item_identities = array();

	/**
	 * The objects for_code() built, by code.
	 *
	 * @var array<string, object>
	 */
	private static $items_built_for_code = array();

	/**
	 * The call for_code() is making while the constructor runs; null for a plain new.
	 *
	 * @var array{code:mixed}|null
	 */
	private static $item_factory_call = null;

	/**
	 * The code this object was built for; null for an ordinary class.
	 *
	 * @var string|null
	 */
	private $constructed_for_code = null;

	/**
	 * Whether this class stands for many codes. A class that answers true is built only through
	 * for_code(), once per code.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	public static function stands_for_many_codes() {
		return false;
	}

	/**
	 * Build the item for a code: the only way to build a class that stands for many codes. A second
	 * call for a code returns the object built first. Called on an ordinary class, it builds the class
	 * as new does (by its class name) and reports the wrong call.
	 *
	 * @since 8.3.0
	 *
	 * @param string $code            The item code: upper-case letters, digits and underscores.
	 * @param mixed  ...$dependencies The constructor's arguments.
	 *
	 * @return static
	 */
	public static function for_code( $code, ...$dependencies ) {

		if ( ! static::stands_for_many_codes() ) {
			_doing_it_wrong(
				esc_html( self::class . '::for_code' ),
				esc_html( sprintf( '%s does not stand for many codes; it is built by its class, as with new.', static::class ) ),
				esc_html( self::item_code_identity_version() )
			);

			return new static( ...$dependencies );
		}

		if ( is_string( $code ) && isset( self::$items_built_for_code[ $code ] ) ) {
			return self::$items_built_for_code[ $code ];
		}

		self::$item_factory_call = array( 'code' => $code );

		try {
			$instance = new static( ...$dependencies );
		} finally {
			// Never leave a code waiting for the next build, even when setup throws.
			self::$item_factory_call = null;
		}

		return $instance;
	}

	/**
	 * The code for_code() built this object for, readable inside setup_action() / setup_trigger().
	 * Null for an ordinary class.
	 *
	 * @since 8.3.0
	 *
	 * @return string|null
	 */
	protected function constructed_for_code() {
		return $this->constructed_for_code;
	}

	/**
	 * Forget every item built in this request.
	 *
	 * @internal Tests only, to build a fixture class again.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	public static function reset_item_identities() {
		self::$item_identities      = array();
		self::$items_built_for_code = array();
		self::$item_factory_call    = null;
	}

	/**
	 * Claim this object's identity before setup. False when the object must set up nothing and
	 * register nothing: its identity was built already, or a shared class came without a valid code.
	 *
	 * @return bool
	 */
	private function claim_item_identity() {

		$factory_call            = self::$item_factory_call;
		self::$item_factory_call = null;

		if ( ! static::stands_for_many_codes() ) {
			return self::claim_identity( 'class:' . static::class );
		}

		$code = $this->valid_factory_code( $factory_call );

		if ( null === $code || ! self::claim_identity( 'code:' . $code ) ) {
			return false;
		}

		$this->constructed_for_code = $code;

		return true;
	}

	/**
	 * The code for_code() passed, when there is one and it is valid; reports why not otherwise.
	 *
	 * @param array{code:mixed}|null $factory_call
	 *
	 * @return string|null
	 */
	private function valid_factory_code( $factory_call ) {

		if ( null === $factory_call ) {
			$this->report_item_identity( sprintf( '%s stands for many codes; build it with for_code(), not new.', static::class ) );

			return null;
		}

		$code = $factory_call['code'];

		if ( ! is_string( $code ) || 1 !== preg_match( '/^[A-Z0-9_]+$/', $code ) ) {
			$this->report_item_identity( sprintf( '%s: an item code is upper-case letters, digits and underscores.', static::class ) );

			return null;
		}

		return $code;
	}

	/**
	 * Mark an identity built. False when it was built already.
	 *
	 * @param string $identity
	 *
	 * @return bool
	 */
	private static function claim_identity( $identity ) {

		if ( isset( self::$item_identities[ $identity ] ) ) {
			return false;
		}

		self::$item_identities[ $identity ] = true;

		return true;
	}

	/**
	 * After setup: whether the object may register. Always true for an ordinary class. For a shared
	 * class, true only when setup set the code it was built for; the object is then the one for_code()
	 * returns for that code.
	 *
	 * @param mixed $code_set The code setup set.
	 *
	 * @return bool
	 */
	private function is_built_for_its_code( $code_set ) {

		if ( null === $this->constructed_for_code ) {
			return true;
		}

		if ( $code_set !== $this->constructed_for_code ) {
			$this->report_item_identity(
				sprintf( '%1$s was built for %2$s but set the code %3$s; it registers nothing.', static::class, $this->constructed_for_code, is_scalar( $code_set ) ? (string) $code_set : gettype( $code_set ) )
			);

			return false;
		}

		self::$items_built_for_code[ $this->constructed_for_code ] = $this;

		return true;
	}

	/**
	 * Report a refused build the WordPress way.
	 *
	 * @param string $message
	 *
	 * @return void
	 */
	private function report_item_identity( $message ) {
		_doing_it_wrong( esc_html( self::class . '::__construct' ), esc_html( $message ), esc_html( self::item_code_identity_version() ) );
	}

	/**
	 * The release that brings item codes, for the notices above. The owner set it; change it here only.
	 *
	 * @return string
	 */
	private static function item_code_identity_version() {
		return '8.3.0';
	}
}
