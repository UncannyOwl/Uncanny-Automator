<?php

namespace Uncanny_Automator\Integrations\Google_Site_Kit;

use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;
use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;

/**
 * Class Google_Site_Kit_Deactivate_Module
 *
 * Deactivates a Site Kit module by removing its slug from the
 * `googlesitekit_active_modules` option. Force-active modules
 * (search-console, site-verification) cannot be deactivated and are guarded
 * against (they are also excluded from the picker).
 *
 * @package Uncanny_Automator\Integrations\Google_Site_Kit
 *
 * @property Google_Site_Kit_Helpers $item_helpers
 */
class Google_Site_Kit_Deactivate_Module extends Action {

	/**
	 * Setup action.
	 *
	 * @return void
	 */
	protected function setup_action() {
		$this->set_integration( 'GOOGLE_SITE_KIT' );
		$this->set_requires_user( false );
		$this->set_action_code( 'GOOGLE_SITE_KIT_DEACTIVATE_MODULE' );
		$this->set_action_meta( 'GOOGLE_SITE_KIT_MODULE' );
		$this->set_sentence(
			sprintf(
				// translators: %1$s: Module.
				esc_html_x( 'Deactivate {{a module:%1$s}}', 'Site Kit by Google', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);
		$this->set_readable_sentence( esc_html_x( 'Deactivate {{a module}}', 'Site Kit by Google', 'uncanny-automator' ) );
	}

	/**
	 * Options.
	 *
	 * @return array
	 */
	public function options() {
		return array(
			array(
				'option_code' => $this->get_action_meta(),
				'label'       => esc_html_x( 'Module', 'Site Kit by Google', 'uncanny-automator' ),
				'input_type'  => 'select',
				'required'    => true,
				'options'     => array(),
				'remote_data' => $this->item_helpers->remote_data_load_config( 'modules_strict' ),
			),
		);
	}

	/**
	 * Define output tokens.
	 *
	 * @return array
	 */
	public function define_tokens() {
		return array(
			'GOOGLE_SITE_KIT_MODULE_SLUG' => array(
				'name' => esc_html_x( 'Module slug', 'Site Kit by Google', 'uncanny-automator' ),
				'type' => 'text',
			),
			'GOOGLE_SITE_KIT_MODULE_NAME' => array(
				'name' => esc_html_x( 'Module name', 'Site Kit by Google', 'uncanny-automator' ),
				'type' => 'text',
			),
		);
	}

	/**
	 * Process action.
	 *
	 * @param int   $user_id     The user ID.
	 * @param array $action_data The action data.
	 * @param int   $recipe_id   The recipe ID.
	 * @param array $args        The args.
	 * @param array $parsed      The parsed options.
	 *
	 * @return bool
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
			$this->add_log_error( 'Site Kit by Google is not active.' );
			return false;
		}

		$slug = isset( $parsed[ $this->get_action_meta() ] ) ? sanitize_text_field( $parsed[ $this->get_action_meta() ] ) : '';

		if ( '' === $slug ) {
			$this->add_log_error( 'No module selected.' );
			return false;
		}

		if ( in_array( $slug, Google_Site_Kit_Helpers::FORCE_ACTIVE_MODULES, true ) ) {
			$this->add_log_error( sprintf( 'Module %s is force-active and cannot be deactivated.', $slug ) );
			return false;
		}

		if ( ! array_key_exists( $slug, $this->item_helpers->get_activatable_modules() ) ) {
			$this->add_log_error( sprintf( 'Unknown module: %s', $slug ) );
			return false;
		}

		// Site Kit's own option: its writers don't take our lock, but our read is strict and our write conditional.
		try {
			Locked_Option_Change::for_wordpress()->change(
				Google_Site_Kit_Helpers::ACTIVE_MODULES_OPTION,
				function ( $stored ) use ( $slug ) {

					$active = is_array( $stored ) ? $stored : array();

					if ( ! in_array( $slug, $active, true ) ) {
						return $stored;
					}

					return array_values( array_diff( $active, array( $slug ) ) );
				},
				array(),
				true,
				false
			);
		} catch ( \RuntimeException $unchanged ) {
			throw Action_Error_Exception::execution_failed( 'The Site Kit module list could not be read or saved, so it was not changed. Try again.' );
		}

		$this->hydrate_tokens(
			array(
				'GOOGLE_SITE_KIT_MODULE_SLUG' => $slug,
				'GOOGLE_SITE_KIT_MODULE_NAME' => $this->item_helpers->get_module_name( $slug ),
			)
		);

		return true;
	}
}
