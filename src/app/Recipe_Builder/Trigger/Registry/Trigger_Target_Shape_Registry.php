<?php
/** The configured trigger target shapes the apps register. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Registry;

/**
 * Every app with configured trigger targets registers its shape here, by class
 * name, and Trigger_Intent_Snapshot canonicalizes each target's configuration
 * through the shape whose members it holds exactly. A configuration no
 * registered shape takes is refused, as the journal refuses any other bad
 * input.
 *
 * Two apps' platform policies may name the same members (Brevo's and Constant
 * Contact's `{schema_version, account_id, list_ids}`: Brevo's lists are numbers,
 * Constant Contact's are text ids). The journal reads a stored target with no
 * app beside it, so the configuration is the shape's that takes it; when more
 * than one takes it, each must write it in the same bytes, or the canonical
 * form, which the platform's intent hash is computed over, would depend on
 * which shape read it.
 *
 * The journal is read on every entry point (connection sync's identity move
 * reads it on cron, where demand-driven loading may never construct the app),
 * so an app registers from a file Composer includes on every request
 * (`autoload.files`), never from its integration class. Registration stays
 * autoload-cold: a shape is built on the first configuration read.
 *
 * @since 8.3.0
 */
final class Trigger_Target_Shape_Registry {

	/**
	 * The registered shape classes.
	 *
	 * @var array<class-string<Trigger_Target_Shape>, true>
	 */
	private static array $classes = array();

	/**
	 * The registered shapes by their members, built on first use.
	 *
	 * @var array<string, Trigger_Target_Shape[]>|null
	 */
	private static ?array $shapes = null;

	/**
	 * Register a shape. Registering the same class again changes nothing.
	 *
	 * @param string $shape_class A Trigger_Target_Shape with a constructor that takes no argument.
	 *
	 * @return void
	 */
	public static function register( string $shape_class ): void {
		self::$classes[ $shape_class ] = true;
		self::$shapes                  = null;
	}

	/**
	 * Forget a shape: its configurations are refused again.
	 *
	 * @param string $shape_class The shape's class.
	 *
	 * @return void
	 */
	public static function unregister( string $shape_class ): void {
		unset( self::$classes[ $shape_class ] );
		self::$shapes = null;
	}

	/**
	 * The configuration as the shape whose members it holds exactly, and that takes what they hold, canonicalizes it.
	 *
	 * @param mixed $values A target's configuration.
	 *
	 * @return array
	 * @throws \InvalidArgumentException When no shape takes it, or every shape with its members refuses what it holds.
	 * @throws \LogicException When the registered shapes are not a valid set, or two of them read it two ways.
	 */
	public static function canonical( $values ): array {
		$shapes    = is_array( $values ) ? ( self::shapes()[ self::key( array_keys( $values ) ) ] ?? array() ) : array();
		$canonical = null;

		foreach ( $shapes as $shape ) {
			try {
				$read = $shape->canonical( $values );
			} catch ( \InvalidArgumentException $refused ) {
				continue;
			}

			if ( array_keys( $read ) !== $shape->members() ) {
				throw new \LogicException( 'A trigger target shape must keep its own members in its own order.' );
			}
			if ( null !== $canonical && $canonical !== $read ) {
				throw new \LogicException( 'Two trigger target shapes read one configuration two ways.' );
			}

			$canonical = $read;
		}

		if ( null === $canonical ) {
			throw new \InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return $canonical;
	}

	/**
	 * The registered shapes by their members.
	 *
	 * @return array<string, Trigger_Target_Shape[]>
	 * @throws \LogicException When a class is no shape.
	 */
	private static function shapes(): array {
		if ( null !== self::$shapes ) {
			return self::$shapes;
		}

		$shapes = array();
		foreach ( array_keys( self::$classes ) as $class ) {
			$shape = class_exists( $class ) ? new $class() : null;
			if ( ! $shape instanceof Trigger_Target_Shape ) {
				throw new \LogicException( 'A registered trigger target shape must implement Trigger_Target_Shape.' );
			}
			$shapes[ self::key( $shape->members() ) ][] = $shape;
		}

		self::$shapes = $shapes;

		return $shapes;
	}

	/**
	 * A set of members as one key, whatever their order; each member encoded,
	 * so no two sets share a key.
	 *
	 * @param array<int, int|string> $members The members.
	 *
	 * @return string
	 */
	private static function key( array $members ): string {
		$members = array_map( 'rawurlencode', array_map( 'strval', $members ) );
		sort( $members, SORT_STRING );

		return implode( ',', $members );
	}
}
