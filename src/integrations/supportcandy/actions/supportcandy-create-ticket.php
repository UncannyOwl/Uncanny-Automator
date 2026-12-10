<?php

namespace Uncanny_Automator\Integrations\Supportcandy;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Supportcandy_Create_Ticket
 *
 * Creates a ticket the way SupportCandy's form does: insert the row, stamp the
 * auth code that lets the ticket link sign a guest in, insert the `report`
 * thread that holds the description, then fire `wpsc_create_new_ticket` so
 * SupportCandy's notifications, default agent assignment and "A ticket is
 * created" run. WPSC_Ticket::insert() alone does none of that, and applies no
 * default priority or category, so an empty one is resolved here as the form
 * resolves it.
 *
 * @package Uncanny_Automator\Integrations\Supportcandy
 *
 * @property Supportcandy_Helpers $item_helpers
 */
class Supportcandy_Create_Ticket extends Action {

	/**
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'SUPPORTCANDY' );
		$this->set_action_code( 'SUPPORTCANDY_CREATE_TICKET' );
		$this->set_action_meta( 'WPSC_SUBJECT' );
		$this->set_requires_user( false );

		// The pill is what opens the fields in the builder.
		$this->set_sentence(
			sprintf(
				/* translators: %1$s: The ticket */
				esc_html_x( 'Create {{a ticket:%1$s}}', 'SupportCandy', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Create {{a ticket}}', 'SupportCandy', 'uncanny-automator' )
		);
	}

	/**
	 * @return array
	 */
	public function options() {

		return array_merge(
			array(
				array(
					'option_code' => $this->get_action_meta(),
					'label'       => esc_html_x( 'Subject', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'text',
					'required'    => true,
				),
				array(
					'option_code' => 'WPSC_DESCRIPTION',
					'label'       => esc_html_x( 'Description', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'textarea',
					'required'    => true,
				),
				array(
					'option_code' => 'WPSC_CUSTOMER_EMAIL',
					'label'       => esc_html_x( 'Customer email', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'email',
					'required'    => true,
					'description' => esc_html_x( 'An existing customer with this email is reused; otherwise a new customer is created.', 'SupportCandy', 'uncanny-automator' ),
				),
				array(
					'option_code' => 'WPSC_CUSTOMER_NAME',
					'label'       => esc_html_x( 'Customer name', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'text',
					'required'    => false,
					'description' => esc_html_x( 'Only used when a new customer is created.', 'SupportCandy', 'uncanny-automator' ),
				),
				array(
					'option_code' => 'WPSC_STATUS',
					'label'       => esc_html_x( 'Status', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'select',
					'required'    => true,
					'options'     => array(),
					'remote_data' => $this->item_helpers->remote_data_load_config( 'statuses_strict' ),
				),
				array(
					'option_code' => 'WPSC_PRIORITY',
					'label'       => esc_html_x( 'Priority', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'select',
					'required'    => false,
					'options'     => array(),
					'remote_data' => $this->item_helpers->remote_data_load_config( 'optional_priorities_strict' ),
				),
				array(
					'option_code' => 'WPSC_CATEGORY',
					'label'       => esc_html_x( 'Category', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'select',
					'required'    => false,
					'options'     => array(),
					'remote_data' => $this->item_helpers->remote_data_load_config( 'optional_categories_strict' ),
				),
				array(
					'option_code' => 'WPSC_AGENT',
					'label'       => esc_html_x( 'Assigned agent', 'SupportCandy', 'uncanny-automator' ),
					'input_type'  => 'select',
					'required'    => false,
					'options'     => array(),
					'remote_data' => $this->item_helpers->remote_data_load_config( 'optional_agents_strict' ),
				),
			),
			$this->item_helpers->custom_field_options()
		);
	}

	/**
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'WPSC_CREATED_TICKET_ID'          => array(
				'name' => esc_html_x( 'Ticket ID', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'int',
			),
			'WPSC_CREATED_TICKET_URL'         => array(
				'name' => esc_html_x( 'Ticket URL', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'url',
			),
			'WPSC_CREATED_TICKET_SUBJECT'     => array(
				'name' => esc_html_x( 'Ticket subject', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'text',
			),
			'WPSC_CREATED_TICKET_STATUS'      => array(
				'name' => esc_html_x( 'Ticket status', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'text',
			),
			'WPSC_CREATED_TICKET_CUSTOMER_ID' => array(
				'name' => esc_html_x( 'Customer ID', 'SupportCandy', 'uncanny-automator' ),
				'type' => 'int',
			),
		);
	}

	/**
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws Action_Error_Exception When a value is missing or invalid, the agent does not exist, or SupportCandy does not create the ticket.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! class_exists( '\WPSC_Ticket' ) || ! class_exists( '\WPSC_Thread' ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'SupportCandy is not available.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$subject     = sanitize_text_field( (string) ( $parsed[ $this->get_action_meta() ] ?? '' ) );
		$description = trim( wp_kses_post( (string) ( $parsed['WPSC_DESCRIPTION'] ?? '' ) ) );
		$email       = sanitize_email( (string) ( $parsed['WPSC_CUSTOMER_EMAIL'] ?? '' ) );
		$status      = absint( $parsed['WPSC_STATUS'] ?? 0 );
		$priority_in = trim( (string) ( $parsed['WPSC_PRIORITY'] ?? '' ) );
		$category_in = trim( (string) ( $parsed['WPSC_CATEGORY'] ?? '' ) );

		if ( '' === $subject || '' === $description ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A subject and a description are required.', 'SupportCandy', 'uncanny-automator' ) );
		}

		if ( ! is_email( $email ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'A valid customer email is required.', 'SupportCandy', 'uncanny-automator' ) );
		}

		if ( '' === $this->item_helpers->label_for_id( 'WPSC_Status', $status )
			|| ( '' !== $priority_in && '' === $this->item_helpers->label_for_id( 'WPSC_Priority', $priority_in ) )
			|| ( '' !== $category_in && '' === $this->item_helpers->label_for_id( 'WPSC_Category', $category_in ) ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'Pick a status, a priority and a category that exist in SupportCandy.', 'SupportCandy', 'uncanny-automator' ) );
		}

		// An empty field takes the default SupportCandy's own form would use.
		$priority = '' === $priority_in ? $this->default_id( 'WPSC_DF_Priority', 'priority' ) : absint( $priority_in );
		$category = '' === $category_in ? $this->default_id( 'WPSC_DF_Category', 'category' ) : absint( $category_in );

		if ( '' === $this->item_helpers->label_for_id( 'WPSC_Priority', $priority ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'No priority was picked, and SupportCandy’s Priority field has no default priority that exists. Pick a priority, or set the field’s default value in SupportCandy.', 'SupportCandy', 'uncanny-automator' ) );
		}

		if ( '' === $this->item_helpers->label_for_id( 'WPSC_Category', $category ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'No category was picked, and SupportCandy’s Category field has no default category that exists. Pick a category, or set the field’s default value in SupportCandy.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$agent_id = absint( $parsed['WPSC_AGENT'] ?? 0 );

		if ( 0 !== $agent_id && null === $this->item_helpers->get_active_agent( $agent_id ) ) {
			throw Action_Error_Exception::not_found(
				sprintf(
					/* translators: %d: The agent ID */
					esc_html_x( 'Agent %d is not an active SupportCandy agent.', 'SupportCandy', 'uncanny-automator' ),
					absint( $agent_id )
				)
			);
		}

		$custom = $this->item_helpers->custom_field_data( $parsed );

		if ( ! empty( $custom['invalid'] ) ) {
			throw Action_Error_Exception::validation_failed(
				sprintf(
					/* translators: %s: Comma-separated custom field names */
					esc_html_x( 'SupportCandy cannot store the value given for: %s.', 'SupportCandy', 'uncanny-automator' ),
					esc_html( implode( ', ', $custom['invalid'] ) )
				)
			);
		}

		$customer = $this->resolve_customer( $email, sanitize_text_field( (string) ( $parsed['WPSC_CUSTOMER_NAME'] ?? '' ) ) );

		if ( null === $customer ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The customer could not be found or created.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$customer_id = $this->item_helpers->model_id( $customer );
		$now         = ( new \DateTime() )->format( 'Y-m-d H:i:s' );

		$data = array_merge(
			$custom['data'],
			array(
				'customer'      => $customer_id,
				'subject'       => $subject,
				'status'        => $status,
				'priority'      => $priority,
				'category'      => $category,
				'date_created'  => $now,
				'date_updated'  => $now,
				'last_reply_on' => $now,
				'last_reply_by' => $customer_id,
				'user_type'     => 0 !== $this->item_helpers->customer_user_id( $customer ) ? 'registered' : 'guest',
				'source'        => 'browser',
			)
		);

		if ( 0 !== $agent_id ) {
			$data['assigned_agent'] = (string) $agent_id;
		}

		// A ticket created in a closed status is closed now, as SupportCandy's own
		// status change marks it, so auto-archive and the closed views see it.
		if ( in_array( $status, $this->item_helpers->closed_status_ids(), true ) ) {
			$data['date_closed'] = $now;
		}

		$ticket = \WPSC_Ticket::insert( $data );

		if ( 0 === $this->item_helpers->model_id( $ticket ) ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'SupportCandy did not create the ticket.', 'SupportCandy', 'uncanny-automator' ) );
		}

		$ticket_id = $this->item_helpers->model_id( $ticket );

		if ( class_exists( '\WPSC_Functions' ) && method_exists( '\WPSC_Functions', 'get_random_string' ) ) {
			$ticket->auth_code = \WPSC_Functions::get_random_string();
			$ticket->save();
		}

		$thread = \WPSC_Thread::insert(
			array(
				'ticket'   => $ticket_id,
				'customer' => $customer_id,
				'type'     => 'report',
				'body'     => $description,
				'source'   => 'browser',
			)
		);

		if ( 0 === $this->item_helpers->model_id( $thread ) ) {
			throw Action_Error_Exception::execution_failed(
				sprintf(
					/* translators: %d: The ticket ID */
					esc_html_x( 'Ticket %d was created, but SupportCandy did not save its description.', 'SupportCandy', 'uncanny-automator' ),
					absint( $ticket_id )
				)
			);
		}

		do_action( 'wpsc_create_new_ticket', $ticket );

		$this->hydrate_tokens(
			array(
				'WPSC_CREATED_TICKET_ID'          => $ticket_id,
				'WPSC_CREATED_TICKET_URL'         => $this->item_helpers->ticket_url( $ticket ),
				'WPSC_CREATED_TICKET_SUBJECT'     => $subject,
				'WPSC_CREATED_TICKET_STATUS'      => $this->item_helpers->label_for_id( 'WPSC_Status', $status ),
				'WPSC_CREATED_TICKET_CUSTOMER_ID' => $customer_id,
			)
		);

		return true;
	}

	/**
	 * The Default value of SupportCandy's Priority or Category field, read the
	 * way its REST create reads it, or 0 when the field or its default is
	 * missing. Read on each run, so a changed default applies to the next one.
	 *
	 * @param string $field_type `WPSC_DF_Priority` or `WPSC_DF_Category`.
	 * @param string $slug       `priority` or `category`.
	 *
	 * @return int
	 */
	private function default_id( $field_type, $slug ) {

		$class = '\\' . $field_type;

		if ( ! class_exists( '\WPSC_Custom_Field' ) || ! class_exists( $class ) ) {
			return 0;
		}

		$cf = \WPSC_Custom_Field::get_cf_by_slug( $slug );

		if ( ! is_object( $cf ) ) {
			return 0;
		}

		// A magic property, so read it before testing it. Priority's
		// get_default_value() reads default_value[0] unchecked.
		$default_value = $cf->default_value;

		if ( empty( $default_value ) ) {
			return 0;
		}

		return absint( $class::get_default_value( $cf ) );
	}

	/**
	 * The customer for an email, created when there is none, so one person's
	 * tickets stay under one customer.
	 *
	 * @param string $email
	 * @param string $name
	 *
	 * @return object|null
	 */
	private function resolve_customer( $email, $name ) {

		$existing = $this->item_helpers->customer_for_email( $email );

		if ( null !== $existing ) {
			return $existing;
		}

		if ( ! class_exists( '\WPSC_Customer' ) || ! method_exists( '\WPSC_Customer', 'insert' ) ) {
			return null;
		}

		$user    = get_user_by( 'email', $email );
		$user_id = ( $user instanceof \WP_User ) ? absint( $user->ID ) : 0;

		if ( '' === $name ) {
			$name = ( 0 !== $user_id ) ? $user->display_name : $email;
		}

		try {
			$customer = \WPSC_Customer::insert(
				array(
					'user'  => $user_id,
					'name'  => $name,
					'email' => $email,
				)
			);
		} catch ( \Exception $e ) {
			return null;
		} catch ( \Error $e ) {
			return null;
		}

		return ( 0 !== $this->item_helpers->model_id( $customer ) ) ? $customer : null;
	}
}
