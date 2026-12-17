<?php

namespace Uncanny_Automator\Integrations\Constant_Contact;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Capability_Discovery;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Value_Objects\Trigger_Intent_Snapshot;

/**
 * The target Constant Contact's live triggers need: one per Constant Contact
 * account, `{schema_version: 1, account_id, list_ids}` with the events its live
 * triggers use, in byte order (Automator-Platform
 * `app/Integrations/ConstantContact/README.md`, "What a site saves" and "The
 * other events"). The platform treats the whole configuration as the target, so
 * saving or deleting a recipe edits the events under one key.
 *
 * `list_ids` is the union of the lists the live contact triggers name (created,
 * updated, unsubscribed), in byte order; it is empty, every contact, when one of
 * them takes "Any list" or the union is more than the platform takes: the
 * `lists_per_target` its listing states for Constant Contact
 * ({@see Capability_Discovery::trigger_limit()}), and while the listing states
 * none, every union is more, as an undeclared capability is never assumed. The
 * site then filters each contact itself, as it does for every recipe whatever is
 * sent. A new list and a sent campaign name no contact: the platform delivers
 * them whatever the lists, and their triggers add none.
 *
 * The account is the connection's `external_user_id`. While the site does not
 * know it yet the target is left out and the build says so
 * ({@see left_out_the_account()}), so the work stays owed until connection sync
 * brings it.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class Constant_Contact_Trigger_Targets {

	/**
	 * Logs a target left out.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * The connection's Constant Contact account id, '' while unknown.
	 *
	 * @var callable
	 */
	private $account;

	/**
	 * The platform's listing, which states the most lists one target names.
	 *
	 * @var Capability_Discovery
	 */
	private $capabilities;

	/**
	 * Whether the last build left the target out for want of the account's id.
	 *
	 * @var bool
	 */
	private $account_left_out = false;

	/**
	 * Returns the live recipes of a trigger code.
	 *
	 * @var callable( string ): array
	 */
	private $recipes_of;

	/**
	 * @param callable|null             $log          Logs a line; automator_log() by default.
	 * @param callable|null             $account      Returns the connection's account id; the helpers' by default.
	 * @param Capability_Discovery|null $capabilities The platform's listing, for its trigger limits.
	 * @param callable|null             $recipes_of   Returns the live recipes of a trigger code; the trigger index's by default.
	 */
	public function __construct( ?callable $log = null, ?callable $account = null, ?Capability_Discovery $capabilities = null, ?callable $recipes_of = null ) {
		$this->log          = $log ?? static function ( $message ) {
			automator_log( $message, 'Constant_Contact_Trigger_Targets', true );
		};
		$this->account      = $account ?? static function () {
			return ( new Constant_Contact_App_Helpers( Constant_Contact_Integration::get_config() ) )->account_id();
		};
		$this->capabilities = $capabilities ?? new Capability_Discovery();
		$this->recipes_of   = $recipes_of ?? static function ( $code ) {
			return Automator()->get->recipes_from_trigger_code( $code );
		};
	}

	/**
	 * The targets of the live recipes.
	 *
	 * @return array[]
	 */
	public function collect() {
		return $this->build( ...$this->live_recipes() );
	}

	/**
	 * The targets of these recipes: none, or the account's one.
	 *
	 * @param array[]                $recipes The recipes of "A contact is created".
	 * @param array<string, array[]> $events  The recipes of every other trigger, by its event.
	 *
	 * @return array[]
	 */
	public function build( array $recipes, array $events = array() ) {
		$this->account_left_out = false;

		$group = $this->group( $recipes, $events );
		if ( null === $group ) {
			return array();
		}

		$account = (string) ( $this->account )();
		if ( '' === $account ) {
			$this->account_left_out = true;
			( $this->log )( 'Constant Contact target left out: the account is not known yet.' );
			return array();
		}

		$target = $this->target( $account, $group['events'], $group['lists'] );
		try {
			Trigger_Intent_Snapshot::canonical_targets( array( $target ) );
		} catch ( \InvalidArgumentException $refusal ) {
			( $this->log )( sprintf( 'Constant Contact target %s left out: %s', $target['client_target_key'], $refusal->getMessage() ) );
			return array();
		}

		return array( $target );
	}

	/**
	 * Whether the last build left the target out for want of the account's id.
	 *
	 * @return bool
	 */
	public function left_out_the_account() {
		return $this->account_left_out;
	}

	/**
	 * The watched account, for the settings page: by target key, with its recipes.
	 *
	 * @return array<string, array>
	 */
	public function collect_accounts() {
		return $this->accounts( ...$this->live_recipes() );
	}

	/**
	 * The watched account of these recipes, by target key.
	 *
	 * @param array[]                $recipes The recipes of "A contact is created".
	 * @param array<string, array[]> $events  The recipes of every other trigger, by its event.
	 *
	 * @return array<string, array>
	 */
	public function accounts( array $recipes, array $events = array() ) {
		$group = $this->group( $recipes, $events );
		if ( null === $group ) {
			return array();
		}

		$account = (string) ( $this->account )();
		$key     = '' !== $account ? self::client_target_key( $account ) : 'constant-contact1-unknown';

		return array(
			$key => array(
				'name'    => esc_html_x( 'Constant Contact account', 'Constant Contact', 'uncanny-automator' ),
				'account' => $account,
				'recipes' => $group['recipes'],
				'unknown' => '' === $account,
			),
		);
	}

	/**
	 * An account's target key: `constant-contact1-` and 40 hex of its id's SHA-256.
	 *
	 * @param string $account The account's `encoded_account_id`.
	 *
	 * @return string
	 */
	public static function client_target_key( $account ) {
		return 'constant-contact1-' . substr( hash( 'sha256', (string) $account ), 0, 40 );
	}

	/**
	 * The live recipes: those of "A contact is created", and those of every other trigger by its event.
	 *
	 * @return array{0: array[], 1: array<string, array[]>}
	 */
	private function live_recipes() {
		$events = array();
		foreach ( Constant_Contact_Trigger_Events::triggers() as $event => $code ) {
			$events[ $event ] = array_values( (array) ( $this->recipes_of )( $code ) );
		}
		$created = $events['contact.created'];
		unset( $events['contact.created'] );

		return array( $created, $events );
	}

	/**
	 * What the live triggers ask of the account: the events, the lists, and the recipes. Null when no trigger is live.
	 *
	 * @param array[]                $recipes The recipes of "A contact is created".
	 * @param array<string, array[]> $events  The recipes of every other trigger, by its event.
	 *
	 * @return array{events: string[], lists: string[], recipes: int[]}|null
	 */
	private function group( array $recipes, array $events ) {
		$lists       = array();
		$any         = false;
		$live        = array();
		$recipes_ids = array();

		$events['contact.created'] = $recipes;
		foreach ( array_intersect_key( $events, Constant_Contact_Trigger_Events::triggers() ) as $event => $event_recipes ) {
			foreach ( (array) $event_recipes as $recipe ) {
				foreach ( (array) ( $recipe['triggers'] ?? array() ) as $trigger ) {
					if ( Constant_Contact_Trigger_Events::is_contact_event( $event ) ) {
						$list = $this->list_of( $trigger );
						if ( null === $list ) {
							continue;
						}
						$any = $any || '-1' === $list;
						if ( '-1' !== $list ) {
							$lists[ $list ] = $list;
						}
					}

					$live[ $event ] = $event;
					if ( 0 < absint( $recipe['ID'] ?? 0 ) ) {
						$recipes_ids[ absint( $recipe['ID'] ) ] = absint( $recipe['ID'] );
					}
				}
			}
		}

		if ( array() === $live ) {
			return null;
		}

		$live = array_values( $live );
		sort( $live, SORT_STRING );

		$lists = array_values( $lists );
		sort( $lists, SORT_STRING );
		$most = $this->capabilities->trigger_limit( 'constant-contact', 'lists_per_target' );
		if ( $any || null === $most || $most < count( $lists ) ) {
			$lists = array();
		}

		$recipes_ids = array_values( $recipes_ids );
		sort( $recipes_ids, SORT_NUMERIC );

		return array(
			'events'  => $live,
			'lists'   => $lists,
			'recipes' => $recipes_ids,
		);
	}

	/**
	 * A contact trigger's List field: '-1' for "Any list", a list id, or null for a trigger that watches nothing.
	 *
	 * @param mixed $trigger The trigger, with its meta.
	 *
	 * @return string|null
	 */
	private function list_of( $trigger ) {
		$meta = is_array( $trigger ) && is_array( $trigger['meta'] ?? null ) ? $trigger['meta'] : array();
		$list = is_scalar( $meta['CONSTANT_CONTACT_LIST'] ?? null ) ? trim( (string) $meta['CONSTANT_CONTACT_LIST'] ) : '';

		return '-1' === $list || 1 === preg_match( Constant_Contact_App_Helpers::LIST_ID_PATTERN, $list ) ? $list : null;
	}

	/**
	 * The account's target.
	 *
	 * @param string   $account The account's id.
	 * @param string[] $events  The events, in byte order.
	 * @param string[] $lists   The lists, in byte order; none is every contact.
	 *
	 * @return array
	 */
	private function target( $account, array $events, array $lists ) {
		return array(
			'client_target_key' => self::client_target_key( $account ),
			'event_types'       => $events,
			'configuration'     => array(
				'schema_version' => 1,
				'account_id'     => $account,
				'list_ids'       => $lists,
			),
		);
	}
}
