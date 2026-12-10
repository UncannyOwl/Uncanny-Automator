<?php

namespace Uncanny_Automator\Integrations\Backwpup;

use Uncanny_Automator\Recipe\Trigger;

/**
 * Class Backwpup_Job_Completed
 *
 * A run counts as completed when every destination it backed up to completed.
 * Errors BackWPup logged without failing an upload don't change that; the
 * Error count token shows them.
 *
 * @package Uncanny_Automator
 * @since 8.2.0
 *
 * @property Backwpup_Helpers $item_helpers
 */
class Backwpup_Job_Completed extends Trigger {

	/**
	 * Trigger definition.
	 *
	 * @return \Uncanny_Automator\Recipe\Trigger_Definition
	 */
	public static function definition() {
		return self::new_definition( 'BACKWPUP_JOB_COMPLETED', 'BACKWPUP' )
			->trigger_type( 'anonymous' )
			->trigger_meta( 'BACKWPUP_JOB' )
			->hook( 'automator_backwpup_job_ended', 10, 3 );
	}

	/**
	 * Setup trigger.
	 *
	 * @return void
	 */
	protected function setup_trigger() {

		$this->set_sentence(
			sprintf(
				/* translators: 1: Backup job */
				esc_html_x( '{{A backup job:%1$s}} is completed', 'BackWPup', 'uncanny-automator' ),
				$this->get_trigger_meta()
			)
		);

		$this->set_readable_sentence( esc_html_x( '{{A backup job}} is completed', 'BackWPup', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array[]
	 */
	public function options() {
		return array( $this->item_helpers->get_job_field( $this->get_trigger_meta() ) );
	}

	/**
	 * Define tokens.
	 *
	 * @param array $trigger The trigger.
	 * @param array $tokens  The tokens.
	 *
	 * @return array
	 */
	public function define_tokens( $trigger, $tokens ) {
		return array_merge( $tokens, Backwpup_Tokens::define_run_tokens() );
	}

	/**
	 * Validate.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return bool
	 */
	public function validate( $trigger, $hook_args ) {

		list( $job_id, $outcome ) = array_pad( (array) $hook_args, 3, null );

		if ( 'completed' !== $outcome || ! is_numeric( $job_id ) || 0 >= (int) $job_id ) {
			return false;
		}

		return $this->item_helpers->matches_job( $trigger['meta'][ $this->get_trigger_meta() ] ?? '', (int) $job_id );
	}

	/**
	 * Hydrate tokens.
	 *
	 * @param array $trigger   The trigger.
	 * @param array $hook_args The hook arguments.
	 *
	 * @return array
	 */
	public function hydrate_tokens( $trigger, $hook_args ) {

		list( $job_id, , $run ) = array_pad( (array) $hook_args, 3, null );

		$token_class = new Backwpup_Tokens( $this->item_helpers );

		return array_merge(
			array( $this->get_trigger_meta() => $this->item_helpers->get_job_name( absint( $job_id ) ) ),
			$token_class->hydrate_run_tokens( absint( $job_id ), $run )
		);
	}
}
