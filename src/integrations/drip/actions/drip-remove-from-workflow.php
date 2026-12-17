<?php

namespace Uncanny_Automator\Integrations\Drip;

use Uncanny_Automator\App_Integrations\App_V3_Route_Writes;

/**
 * Remove a subscriber from a Drip workflow, paused ones included, on
 * `/v3/drip/remove-from-workflow`.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 *
 * @property Drip_App_Helpers $helpers
 * @property Drip_Api_Caller $api
 */
class Drip_Remove_From_Workflow extends \Uncanny_Automator\Recipe\App_Action {

	// A /v3 write the platform takes as a job yields no tokens: its completion only finishes the step.
	use \Uncanny_Automator\Recipe\Background_Job_Without_Tokens;

	use App_V3_Route_Writes;

	/**
	 * Setup the action.
	 *
	 * @return void
	 */
	public function setup_action() {
		$this->set_integration( 'DRIP' );
		$this->set_action_code( 'DRIP_REMOVE_FROM_WORKFLOW' );
		$this->set_action_meta( 'DRIP_WORKFLOW' );
		$this->set_is_pro( false );
		$this->set_requires_user( false );
		$this->set_background_processing( true );
		$this->set_support_link( Automator()->get_author_support_link( $this->get_action_code(), 'knowledge-base/drip/' ) );
		$this->set_readable_sentence( esc_html_x( 'Remove {{a subscriber}} from {{a workflow}}', 'Drip', 'uncanny-automator' ) );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: email, %2$s: workflow
				esc_html_x( 'Remove {{a subscriber:%1$s}} from {{a workflow:%2$s}}', 'Drip', 'uncanny-automator' ),
				'EMAIL:' . $this->get_action_meta(),
				$this->get_action_meta()
			)
		);
	}

	/**
	 * Define options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			$this->helpers->get_account_option_config(),
			$this->helpers->get_workflow_option_config( $this->get_action_meta(), 'all' ),
			$this->helpers->get_email_option_config(),
		);
	}

	/**
	 * Process the action.
	 *
	 * @param int   $user_id
	 * @param array $action_data
	 * @param int   $recipe_id
	 * @param array $args
	 * @param array $parsed
	 *
	 * @return bool
	 * @throws \Exception If the API request fails.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$account  = $this->helpers->account_from_parsed( $parsed );
		$workflow = $this->helpers->required_from_parsed( $parsed, $this->get_action_meta(), esc_html_x( 'Workflow', 'Drip', 'uncanny-automator' ) );
		$email    = $this->helpers->validate_email( $parsed['EMAIL'] ?? '' );

		// A /v3 write the platform takes as a background job is recorded, and the step waits for it.
		$this->deferred( $this->api->remove_from_workflow( $email, $workflow, $action_data, $account ) );

		return true;
	}
}
