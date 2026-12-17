<?php
/**
 * A form receives a response
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Forms_Response_Received
 *
 * Someone submits a new response to the recipe's form. The platform reads the
 * watched forms' responses and delivers each new one
 * (Google_Forms_Event_Fanout); this trigger only decides which recipes it
 * belongs to and fills their tokens. An anonymous run: the respondent's email
 * is a token and never binds a user (R1). An edit of an earlier response never
 * fires: that is "A response to {{a form}} is updated". The tokens and the
 * match are shared with it (Google_Forms_Response_Trigger).
 *
 * @since 8.3.0
 *
 * @property Google_Forms_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 */
class Google_Forms_Response_Received extends App_Trigger {

	use Google_Forms_Response_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_FORMS_RESPONSE_RECEIVED', 'GOOGLE_FORMS' )
			->trigger_meta( 'FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_forms_response_submitted', 10, 3 );
	}

	/**
	 * Setup the trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {
		$this->set_uses_api( true );
		$this->require_triggers_enabled();

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the Form field */
				esc_html_x( '{{A form:%1$s}} receives a response', 'Google Forms', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A form}} receives a response', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array( $this->helpers->get_form_trigger_option_config( $this->get_trigger_meta() ) );
	}
}
