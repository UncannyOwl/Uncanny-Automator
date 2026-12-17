<?php
/**
 * A response to a form is updated
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\Recipe\App_Trigger;

/**
 * Class Google_Forms_Response_Updated
 *
 * Someone edits a response to the recipe's form and submits it again. The
 * platform reads the watched forms' responses and delivers each later
 * submission of a response it has seen as `response.updated`
 * (Google_Forms_Event_Fanout); two edits between two of its reads are one.
 * A new response never fires it: that is "{{A form}} receives a response".
 * The tokens and the match are the response trigger's
 * (Google_Forms_Response_Trigger), with the answers as they are after the
 * edit. An anonymous run: the respondent's email is a token and never binds a
 * user.
 *
 * @since 8.3.0
 *
 * @property Google_Forms_App_Helpers $helpers
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 */
class Google_Forms_Response_Updated extends App_Trigger {

	use Google_Forms_Response_Trigger;

	/**
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'GOOGLE_FORMS_RESPONSE_UPDATED', 'GOOGLE_FORMS' )
			->trigger_meta( 'FORM' )
			->trigger_type( 'anonymous' )
			->hook( 'automator_google_forms_response_updated', 10, 3 );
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
				esc_html_x( 'A response to {{a form:%1$s}} is updated', 'Google Forms', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( 'A response to {{a form}} is updated', 'Google Forms', 'uncanny-automator' ) );
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_form_trigger_option_config(
				$this->get_trigger_meta(),
				esc_html_x( "New responses, and edits made before the form is watched, don't run this recipe. Two edits between two checks run it once.", 'Google Forms', 'uncanny-automator' )
			),
		);
	}
}
