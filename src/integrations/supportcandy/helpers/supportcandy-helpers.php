<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\Recipe\Abstract_Helpers;

/**
 * Class Supportcandy_Helpers
 *
 * Option segments, model readers and the shared token and custom-field
 * families for the SupportCandy integration.
 *
 * Statuses, priorities, categories and agents are user-defined rows, so every
 * picker is read from the plugin when the recipe is built. A ticket belongs to
 * a WPSC_Customer, not to a WordPress user: the customer's `user` is 0 for a
 * guest, and is linked by email for everyone else, so it is never a vetted run
 * user (R1) and is exposed as a token instead.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_Helpers extends Abstract_Helpers {

	/**
	 * "Any" sentinel used by trigger dropdowns.
	 */
	const ANY = '-1';

	/**
	 * Upper bound on rows pulled into a selector.
	 */
	const OPTIONS_LIMIT = 500;

	/**
	 * @var Supportcandy_Tokens|null
	 */
	private $tokens = null;

	/**
	 * @var Supportcandy_Custom_Fields|null
	 */
	private $custom_fields = null;

	/**
	 * @var Supportcandy_People|null
	 */
	private $people = null;

	/**
	 * @var Supportcandy_Ticket_Queries|null
	 */
	private $queries = null;

	/* -------------------------------------------------------------------------
	 * remote_data segments.
	 * ---------------------------------------------------------------------- */

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_statuses( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->model_options( 'WPSC_Status', true, esc_html_x( 'Any status', 'SupportCandy', 'uncanny-automator' ) ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_statuses_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->model_options( 'WPSC_Status', false, '' ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_priorities( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->model_options( 'WPSC_Priority', true, esc_html_x( 'Any priority', 'SupportCandy', 'uncanny-automator' ) ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_priorities_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->model_options( 'WPSC_Priority', false, '' ) );
	}

	/**
	 * For an optional priority field: an empty choice comes first, and an empty
	 * field takes SupportCandy's default priority.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_optional_priorities_strict( $request ): array {
		unset( $request );

		$none = array(
			'value' => '',
			'text'  => esc_html_x( "SupportCandy's default priority", 'SupportCandy', 'uncanny-automator' ),
		);

		return $this->remote_data_success( array_merge( array( $none ), $this->model_options( 'WPSC_Priority', false, '' ) ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_categories_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->model_options( 'WPSC_Category', false, '' ) );
	}

	/**
	 * For an optional category field: an empty choice comes first, and an empty
	 * field takes SupportCandy's default category.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_optional_categories_strict( $request ): array {
		unset( $request );

		$none = array(
			'value' => '',
			'text'  => esc_html_x( "SupportCandy's default category", 'SupportCandy', 'uncanny-automator' ),
		);

		return $this->remote_data_success( array_merge( array( $none ), $this->model_options( 'WPSC_Category', false, '' ) ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_agents( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->agent_options( true ) );
	}

	/**
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_agents_strict( $request ): array {
		unset( $request );
		return $this->remote_data_success( $this->agent_options( false ) );
	}

	/**
	 * For an optional agent field: an optional select would otherwise pick its
	 * first agent, so an empty choice comes first.
	 *
	 * @param mixed $request
	 *
	 * @return array
	 */
	protected function remote_data_get_optional_agents_strict( $request ): array {
		unset( $request );

		$none = array(
			'value' => '',
			'text'  => esc_html_x( "SupportCandy's default assignment", 'SupportCandy', 'uncanny-automator' ),
		);

		return $this->remote_data_success( array_merge( array( $none ), $this->agent_options( false ) ) );
	}

	/* -------------------------------------------------------------------------
	 * Option builders.
	 * ---------------------------------------------------------------------- */

	/**
	 * Value/text list from one of the id + name lookup models (statuses,
	 * priorities, categories).
	 *
	 * @param string $model       Unqualified SupportCandy class name.
	 * @param bool   $include_any Whether to prepend the "Any" sentinel.
	 * @param string $any_label   Label for the sentinel.
	 *
	 * @return array
	 */
	public function model_options( $model, $include_any, $any_label ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'value' => self::ANY,
				'text'  => $any_label,
			);
		}

		foreach ( $this->find_rows( $model ) as $row ) {

			$id = $this->model_id( $row );

			if ( 0 === $id ) {
				continue;
			}

			$options[] = array(
				'value' => (string) $id,
				'text'  => $this->row_label( $row, $id ),
			);
		}

		return $options;
	}

	/**
	 * The agents SupportCandy's own Agents list shows: active, and not an
	 * agent group.
	 *
	 * @param bool $include_any
	 *
	 * @return array
	 */
	public function agent_options( $include_any ) {

		$options = array();

		if ( $include_any ) {
			$options[] = array(
				'value' => self::ANY,
				'text'  => esc_html_x( 'Any agent', 'SupportCandy', 'uncanny-automator' ),
			);
		}

		$filter = array(
			'meta_query' => array(
				'relation' => 'AND',
				$this->clause( 'is_active', '=', 1 ),
				$this->clause( 'is_agentgroup', '=', 0 ),
			),
		);

		foreach ( $this->find_rows( 'WPSC_Agent', $filter ) as $row ) {

			$id = $this->model_id( $row );

			if ( 0 === $id ) {
				continue;
			}

			$options[] = array(
				'value' => (string) $id,
				'text'  => $this->row_label( $row, $id ),
			);
		}

		return $options;
	}

	/**
	 * Run find() on a SupportCandy model and return the row objects.
	 *
	 * find() is paginated (20 rows by default) and returns
	 * array( 'total_items', 'results' ), so the limit is always passed.
	 *
	 * @param string $model  Unqualified SupportCandy class name.
	 * @param array  $filter Extra filter keys.
	 *
	 * @return array
	 */
	public function find_rows( $model, $filter = array() ) {

		$class = '\\' . $model;

		if ( ! class_exists( $class ) || ! method_exists( $class, 'find' ) ) {
			return array();
		}

		$filter = array_merge(
			array( 'items_per_page' => self::OPTIONS_LIMIT ),
			$filter
		);

		try {
			$response = call_user_func( array( $class, 'find' ), $filter );
		} catch ( \Throwable $e ) {
			return array();
		}

		if ( ! is_array( $response ) || ! isset( $response['results'] ) ) {
			return array();
		}

		return is_array( $response['results'] ) ? $response['results'] : array();
	}

	/**
	 * Readable label for a lookup row, falling back to the id.
	 *
	 * @param object $row
	 * @param int    $id
	 *
	 * @return string
	 */
	public function row_label( $row, $id ) {

		$name = trim( (string) $this->entity_attr( $row, 'name' ) );

		if ( '' === $name ) {
			/* translators: %d: The record ID */
			return sprintf( esc_html_x( '#%d', 'SupportCandy', 'uncanny-automator' ), $id );
		}

		return $name;
	}

	/* -------------------------------------------------------------------------
	 * Entity readers.
	 *
	 * SupportCandy models serve their columns from __get() and declare no
	 * __isset(), so isset() and empty() on a model property are always false
	 * and true. Every reader here reads the value and compares it.
	 * ---------------------------------------------------------------------- */

	/**
	 * Id of a SupportCandy model, or 0.
	 *
	 * @param mixed $entity
	 *
	 * @return int
	 */
	public function model_id( $entity ) {

		if ( ! is_object( $entity ) ) {
			return 0;
		}

		return absint( $this->entity_attr( $entity, 'id' ) );
	}

	/**
	 * Load a ticket by id, whether or not it is deleted, or null.
	 *
	 * @param mixed $ticket_id
	 *
	 * @return object|null
	 */
	public function get_ticket( $ticket_id ) {

		$ticket_id = absint( $ticket_id );

		if ( 0 === $ticket_id || ! class_exists( '\WPSC_Ticket' ) ) {
			return null;
		}

		try {
			$ticket = new \WPSC_Ticket( $ticket_id );
		} catch ( \Throwable $e ) {
			return null;
		}

		return ( 0 !== $this->model_id( $ticket ) ) ? $ticket : null;
	}

	/**
	 * Is the ticket active, that is, not in SupportCandy's deleted list?
	 *
	 * @param mixed $ticket
	 *
	 * @return bool
	 */
	public function is_active_ticket( $ticket ) {
		return 0 !== $this->model_id( $ticket ) && 1 === absint( $this->entity_attr( $ticket, 'is_active' ) );
	}

	/**
	 * Read a property off a SupportCandy model, or null when it cannot be read.
	 *
	 * @param mixed  $entity
	 * @param string $property
	 *
	 * @return mixed|null
	 */
	public function entity_attr( $entity, $property ) {

		if ( ! is_object( $entity ) ) {
			return null;
		}

		try {
			$value = $entity->{$property};
		} catch ( \Throwable $e ) {
			return null;
		}

		return $value;
	}

	/**
	 * Id of a referenced model (status, priority, category, customer…).
	 *
	 * Models hydrate references into objects on read, while the change hooks
	 * pass raw ids, so both shapes arrive here.
	 *
	 * @param mixed $value
	 *
	 * @return int
	 */
	public function ref_id( $value ) {

		if ( is_object( $value ) ) {
			return $this->model_id( $value );
		}

		if ( is_array( $value ) ) {
			$first = reset( $value );
			return false === $first ? 0 : $this->ref_id( $first );
		}

		return is_scalar( $value ) ? absint( $value ) : 0;
	}

	/**
	 * Every id in a multi-value reference (assigned agents, tags).
	 *
	 * @param mixed $value
	 *
	 * @return int[]
	 */
	public function ref_ids( $value ) {

		if ( ! is_array( $value ) ) {
			$single = $this->ref_id( $value );
			return 0 === $single ? array() : array( $single );
		}

		$ids = array();

		foreach ( $value as $item ) {
			$id = $this->ref_id( $item );
			if ( 0 !== $id ) {
				$ids[] = $id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * Readable name of a referenced model.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function ref_label( $value ) {

		if ( is_object( $value ) ) {
			$name = $this->entity_attr( $value, 'name' );
			if ( is_scalar( $name ) && '' !== trim( (string) $name ) ) {
				return (string) $name;
			}
		}

		return '';
	}

	/**
	 * Comma-separated labels for a multi-value reference.
	 *
	 * @param mixed $value
	 *
	 * @return string
	 */
	public function ref_labels( $value ) {

		$labels = array();

		foreach ( (array) $value as $item ) {
			$label = $this->ref_label( $item );
			if ( '' !== $label ) {
				$labels[] = $label;
			}
		}

		return implode( ', ', $labels );
	}

	/**
	 * Name of a lookup row by id, for hooks that pass a bare id.
	 *
	 * @param string $model
	 * @param mixed  $id
	 *
	 * @return string
	 */
	public function label_for_id( $model, $id ) {

		$id    = absint( $id );
		$class = '\\' . $model;

		if ( 0 === $id || ! class_exists( $class ) ) {
			return '';
		}

		try {
			$row = new $class( $id );
		} catch ( \Throwable $e ) {
			return '';
		}

		return $this->ref_label( $row );
	}

	/* -------------------------------------------------------------------------
	 * Customers and agents (Supportcandy_People).
	 * ---------------------------------------------------------------------- */

	/**
	 * @param mixed $customer
	 *
	 * @return int
	 */
	public function customer_user_id( $customer ) {
		return $this->people()->customer_user_id( $customer );
	}

	/**
	 * @param int $user_id
	 *
	 * @return object|null
	 */
	public function customer_for_user( $user_id ) {
		return $this->people()->customer_for_user( $user_id );
	}

	/**
	 * @param string $email
	 *
	 * @return object|null
	 */
	public function customer_for_email( $email ) {
		return $this->people()->customer_for_email( $email );
	}

	/**
	 * @param mixed $customer_id
	 *
	 * @return object|null
	 */
	public function get_customer( $customer_id ) {
		return $this->people()->get_customer( $customer_id );
	}

	/**
	 * @param mixed $agent_id
	 *
	 * @return object|null
	 */
	public function get_active_agent( $agent_id ) {
		return $this->people()->get_active_agent( $agent_id );
	}

	/**
	 * @param mixed $agent
	 *
	 * @return int
	 */
	public function agent_customer_id( $agent ) {
		return $this->people()->agent_customer_id( $agent );
	}

	/**
	 * @param mixed $prev
	 * @param mixed $current
	 *
	 * @return array
	 */
	public function added_agents( $prev, $current ) {
		return $this->people()->added_agents( $prev, $current );
	}

	/**
	 * @param mixed $agents
	 *
	 * @return string
	 */
	public function agent_emails( $agents ) {
		return $this->people()->agent_emails( $agents );
	}

	/**
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function is_agent_user( $user_id ) {
		return $this->people()->is_agent_user( $user_id );
	}

	/* -------------------------------------------------------------------------
	 * Writes.
	 * ---------------------------------------------------------------------- */

	/**
	 * Run a SupportCandy write with the request context its listeners read set
	 * for this write, then restore it.
	 *
	 * change_status(), change_assignee(), delete_ticket() and
	 * delete_permanently() act on WPSC_Individual_Ticket::$ticket, and the
	 * after-reply status rule reads $reply_profile. SupportCandy's emails leave
	 * out its current user, so a reply or note runs as its agent; they also add
	 * the request's posted `cc` and `bcc`, which a recipe run doesn't own, so
	 * those are held back. When a recipe runs inside SupportCandy's own request
	 * all of this still holds that request's values, so it is always restored.
	 *
	 * @param object      $ticket
	 * @param callable    $callback
	 * @param string|null $reply_profile      Null leaves the profile as it is.
	 * @param string|null $current_user_email Null leaves SupportCandy's current user as it is.
	 *
	 * @return void
	 */
	public function with_current_ticket( $ticket, $callback, $reply_profile = null, $current_user_email = null ) {

		$prev_ticket  = \WPSC_Individual_Ticket::$ticket;
		$prev_profile = \WPSC_Individual_Ticket::$reply_profile;
		$switch_user  = null !== $current_user_email && class_exists( '\WPSC_Current_User' );
		$prev_user    = $switch_user ? \WPSC_Current_User::$current_user : null;
		$held         = array_flip( array( 'cc', 'bcc' ) );

		// Set aside for the fire and put back after it; the values are never read.
		$prev_post = array_intersect_key( $_POST, $held ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$_POST     = array_diff_key( $_POST, $held ); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		\WPSC_Individual_Ticket::$ticket = $ticket;

		if ( null !== $reply_profile ) {
			\WPSC_Individual_Ticket::$reply_profile = $reply_profile;
		}

		try {
			if ( $switch_user ) {
				\WPSC_Current_User::change_current_user( (string) $current_user_email );
			}

			call_user_func( $callback );
		} finally {
			\WPSC_Individual_Ticket::$ticket        = $prev_ticket;
			\WPSC_Individual_Ticket::$reply_profile = $prev_profile;

			if ( $switch_user ) {
				\WPSC_Current_User::$current_user = $prev_user;
			}

			$_POST = array_merge( $_POST, $prev_post ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
	}

	/* -------------------------------------------------------------------------
	 * Ticket queries (Supportcandy_Ticket_Queries).
	 * ---------------------------------------------------------------------- */

	/**
	 * @return int[]
	 */
	public function closed_status_ids() {
		return $this->queries()->closed_status_ids();
	}

	/**
	 * @param array $clauses
	 *
	 * @return int
	 */
	public function count_tickets( array $clauses ) {
		return $this->queries()->count_tickets( $clauses );
	}

	/**
	 * @param array $clauses
	 * @param int   $items_per_page 0 removes the LIMIT.
	 *
	 * @return array
	 */
	public function query_tickets( array $clauses, $items_per_page = 0 ) {
		return $this->queries()->query_tickets( $clauses, $items_per_page );
	}

	/**
	 * @param string $slug
	 * @param string $compare
	 * @param mixed  $val
	 *
	 * @return array
	 */
	public function clause( $slug, $compare, $val ) {
		return $this->queries()->clause( $slug, $compare, $val );
	}

	/* -------------------------------------------------------------------------
	 * Hook payloads and selections.
	 * ---------------------------------------------------------------------- */

	/**
	 * Read the ( $ticket, $prev, $new, $customer_id ) payload the
	 * wpsc_change_* hooks share. $prev and $new are ids for status and
	 * priority but arrays of WPSC_Agent for the assignee, so callers normalise
	 * them for their own hook.
	 *
	 * @param array $hook_args
	 *
	 * @return array|null
	 */
	public function read_change( $hook_args ) {

		$ticket = $hook_args[0] ?? null;

		if ( ! is_object( $ticket ) || 0 === $this->model_id( $ticket ) ) {
			return null;
		}

		return array(
			'ticket_id'   => $this->model_id( $ticket ),
			'ticket'      => $ticket,
			'prev'        => $hook_args[1] ?? null,
			'new'         => $hook_args[2] ?? null,
			'customer_id' => is_scalar( $hook_args[3] ?? null ) ? absint( $hook_args[3] ) : 0,
		);
	}

	/**
	 * Does a saved selector value match, treating "Any" as a wildcard? The
	 * sentinel is compared as a string before any cast: absint( '-1' ) is 1.
	 *
	 * @param mixed $selected
	 * @param mixed $actual
	 *
	 * @return bool
	 */
	public function matches( $selected, $actual ) {

		$selected = (string) $selected;

		if ( '' === $selected ) {
			return false;
		}

		if ( self::ANY === $selected ) {
			return true;
		}

		return absint( $selected ) === absint( $actual );
	}

	/**
	 * Does a saved selector value match any id in a list? "Any" needs at least
	 * one id.
	 *
	 * @param mixed $selected
	 * @param array $actual_ids
	 *
	 * @return bool
	 */
	public function matches_any( $selected, $actual_ids ) {

		$selected = (string) $selected;

		if ( '' === $selected ) {
			return false;
		}

		if ( self::ANY === $selected ) {
			return ! empty( $actual_ids );
		}

		return in_array( absint( $selected ), array_map( 'absint', (array) $actual_ids ), true );
	}

	/**
	 * A required field's saved value, or null so the caller fails closed.
	 *
	 * @param array  $trigger
	 * @param string $option_code
	 *
	 * @return string|null
	 */
	public function required_meta_value( $trigger, $option_code ) {

		if ( ! isset( $trigger['meta'][ $option_code ] ) ) {
			return null;
		}

		$value = (string) $trigger['meta'][ $option_code ];

		return '' === $value ? null : $value;
	}

	/* -------------------------------------------------------------------------
	 * Tokens.
	 * ---------------------------------------------------------------------- */

	/**
	 * Trigger token definition.
	 *
	 * @param string $id
	 * @param string $name
	 * @param string $type
	 *
	 * @return array
	 */
	public function token_def( $id, $name, $type ) {
		return array(
			'tokenId'   => $id,
			'tokenName' => $name,
			'tokenType' => $type,
		);
	}

	/**
	 * Map every token id in a definition list to an empty string.
	 *
	 * @param array $definitions
	 *
	 * @return array
	 */
	public function empty_keyset( $definitions ) {

		$keyset = array();

		foreach ( $definitions as $definition ) {
			$keyset[ $definition['tokenId'] ] = '';
		}

		return $keyset;
	}

	/**
	 * @return array
	 */
	public function ticket_token_definitions() {
		return $this->tokens()->ticket_definitions();
	}

	/**
	 * @param mixed $ticket Ticket object or id.
	 *
	 * @return array
	 */
	public function hydrate_ticket_tokens( $ticket ) {
		return $this->tokens()->hydrate_ticket( $ticket );
	}

	/**
	 * @return array
	 */
	public function reply_token_definitions() {
		return $this->tokens()->reply_definitions();
	}

	/**
	 * @param mixed $thread
	 *
	 * @return array
	 */
	public function hydrate_reply_tokens( $thread ) {
		return $this->tokens()->hydrate_reply( $thread );
	}

	/**
	 * @return array
	 */
	public function note_token_definitions() {
		return $this->tokens()->note_definitions();
	}

	/**
	 * @param mixed $thread
	 *
	 * @return array
	 */
	public function hydrate_note_tokens( $thread ) {
		return $this->tokens()->hydrate_note( $thread );
	}

	/**
	 * Ticket permalink; get_url() builds it from settings that may be unset.
	 *
	 * @param object $ticket
	 *
	 * @return string
	 */
	public function ticket_url( $ticket ) {

		if ( ! is_object( $ticket ) || ! method_exists( $ticket, 'get_url' ) ) {
			return '';
		}

		try {
			$url = $ticket->get_url();
		} catch ( \Throwable $e ) {
			return '';
		}

		return is_string( $url ) ? $url : '';
	}

	/* -------------------------------------------------------------------------
	 * Custom fields ("Create a ticket").
	 * ---------------------------------------------------------------------- */

	/**
	 * One action field per offered custom field.
	 *
	 * @return array
	 */
	public function custom_field_options() {
		return $this->custom_fields()->options();
	}

	/**
	 * Ticket columns for the offered custom fields from the action's values.
	 *
	 * @param array $parsed
	 *
	 * @return array array( 'data' => slug => value, 'invalid' => field names ).
	 */
	public function custom_field_data( $parsed ) {
		return $this->custom_fields()->ticket_data( $parsed );
	}

	/**
	 * @return Supportcandy_Tokens
	 */
	private function tokens() {

		if ( null === $this->tokens ) {
			$this->tokens = new Supportcandy_Tokens( $this );
		}

		return $this->tokens;
	}

	/**
	 * @return Supportcandy_Custom_Fields
	 */
	private function custom_fields() {

		if ( null === $this->custom_fields ) {
			$this->custom_fields = new Supportcandy_Custom_Fields( $this );
		}

		return $this->custom_fields;
	}

	/**
	 * @return Supportcandy_People
	 */
	private function people() {

		if ( null === $this->people ) {
			$this->people = new Supportcandy_People( $this );
		}

		return $this->people;
	}

	/**
	 * @return Supportcandy_Ticket_Queries
	 */
	private function queries() {

		if ( null === $this->queries ) {
			$this->queries = new Supportcandy_Ticket_Queries();
		}

		return $this->queries;
	}
}
