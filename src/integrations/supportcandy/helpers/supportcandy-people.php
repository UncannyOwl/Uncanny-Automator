<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

/**
 * Class Supportcandy_People
 *
 * Customers and agents.
 *
 * A customer is not a WordPress user: its `user` is 0 for a guest and is
 * linked by email for everyone else. An agent has its own customer record,
 * which is who a reply or note written as that agent comes from.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 */
class Supportcandy_People {

	/**
	 * @var Supportcandy_Helpers
	 */
	private $helpers;

	/**
	 * @param Supportcandy_Helpers $helpers
	 */
	public function __construct( $helpers ) {
		$this->helpers = $helpers;
	}

	/**
	 * WordPress user id behind a customer, or 0 for a guest. `user` is a
	 * wp_user reference, so the model hands back a WP_User object.
	 *
	 * @param mixed $customer
	 *
	 * @return int
	 */
	public function customer_user_id( $customer ) {

		if ( ! is_object( $customer ) ) {
			return 0;
		}

		$user = $this->helpers->entity_attr( $customer, 'user' );

		if ( $user instanceof \WP_User ) {
			return absint( $user->ID );
		}

		return is_scalar( $user ) ? absint( $user ) : 0;
	}

	/**
	 * Customer row for a WordPress user, or null. Reads only:
	 * WPSC_Customer::get_by_user_id() inserts a row for a user who has none.
	 *
	 * @param int $user_id
	 *
	 * @return object|null
	 */
	public function customer_for_user( $user_id ) {

		$user_id = absint( $user_id );

		if ( 0 === $user_id ) {
			return null;
		}

		$rows = $this->helpers->find_rows(
			'WPSC_Customer',
			array(
				'items_per_page' => 1,
				'meta_query'     => array(
					'relation' => 'AND',
					$this->helpers->clause( 'user', '=', $user_id ),
				),
			)
		);

		$customer = $rows[0] ?? null;

		return ( 0 !== $this->helpers->model_id( $customer ) ) ? $customer : null;
	}

	/**
	 * Customer row for an email address, or null.
	 *
	 * @param string $email
	 *
	 * @return object|null
	 */
	public function customer_for_email( $email ) {

		$email = trim( (string) $email );

		if ( '' === $email || ! class_exists( '\WPSC_Customer' ) || ! method_exists( '\WPSC_Customer', 'get_by_email' ) ) {
			return null;
		}

		try {
			$customer = \WPSC_Customer::get_by_email( $email );
		} catch ( \Throwable $e ) {
			return null;
		}

		return ( 0 !== $this->helpers->model_id( $customer ) ) ? $customer : null;
	}

	/**
	 * Customer row by id, or null.
	 *
	 * @param mixed $customer_id
	 *
	 * @return object|null
	 */
	public function get_customer( $customer_id ) {
		return $this->load( 'WPSC_Customer', $customer_id );
	}

	/**
	 * An agent a recipe may act as or assign: it exists, is active and is not
	 * an agent group. Pickers are filtered when the recipe is built; this is
	 * the run-time check.
	 *
	 * @param mixed $agent_id
	 *
	 * @return object|null
	 */
	public function get_active_agent( $agent_id ) {

		$agent = $this->load( 'WPSC_Agent', $agent_id );

		if ( null === $agent || 1 !== absint( $this->helpers->entity_attr( $agent, 'is_active' ) ) ) {
			return null;
		}

		return 0 === absint( $this->helpers->entity_attr( $agent, 'is_agentgroup' ) ) ? $agent : null;
	}

	/**
	 * Id of an agent's customer record, or 0.
	 *
	 * @param mixed $agent
	 *
	 * @return int
	 */
	public function agent_customer_id( $agent ) {
		return $this->helpers->ref_id( $this->helpers->entity_attr( $agent, 'customer' ) );
	}

	/**
	 * Agents in $current that are not in $prev.
	 *
	 * @param mixed $prev
	 * @param mixed $current
	 *
	 * @return array
	 */
	public function added_agents( $prev, $current ) {

		$prev_ids = $this->helpers->ref_ids( $prev );
		$added    = array();

		foreach ( (array) $current as $agent ) {

			$id = $this->helpers->ref_id( $agent );

			if ( 0 !== $id && ! in_array( $id, $prev_ids, true ) && ! isset( $added[ $id ] ) ) {
				$added[ $id ] = $agent;
			}
		}

		return array_values( $added );
	}

	/**
	 * Comma-separated email addresses of the agents' customer records.
	 *
	 * @param mixed $agents
	 *
	 * @return string
	 */
	public function agent_emails( $agents ) {

		$emails = array();

		foreach ( (array) $agents as $agent ) {

			$email = (string) $this->helpers->entity_attr( $this->helpers->entity_attr( $agent, 'customer' ), 'email' );

			if ( '' !== $email ) {
				$emails[] = $email;
			}
		}

		return implode( ', ', array_unique( $emails ) );
	}

	/**
	 * Is this WordPress user an active support agent? SupportCandy's own test:
	 * an agent row for the user with `is_active` = 1.
	 *
	 * @param int $user_id
	 *
	 * @return bool
	 */
	public function is_agent_user( $user_id ) {

		$user_id = absint( $user_id );

		if ( 0 === $user_id || ! class_exists( '\WPSC_Agent' ) || ! method_exists( '\WPSC_Agent', 'get_by_user_id' ) ) {
			return false;
		}

		try {
			$agent = \WPSC_Agent::get_by_user_id( $user_id );
		} catch ( \Throwable $e ) {
			return false;
		}

		return 0 !== $this->helpers->model_id( $agent ) && 1 === absint( $this->helpers->entity_attr( $agent, 'is_active' ) );
	}

	/**
	 * A customer or agent row by id, or null.
	 *
	 * @param string $model
	 * @param mixed  $id
	 *
	 * @return object|null
	 */
	private function load( $model, $id ) {

		$id    = absint( $id );
		$class = '\\' . $model;

		if ( 0 === $id || ! class_exists( $class ) ) {
			return null;
		}

		try {
			$row = new $class( $id );
		} catch ( \Throwable $e ) {
			return null;
		}

		return ( 0 !== $this->helpers->model_id( $row ) ) ? $row : null;
	}
}
