<?php

namespace Uncanny_Automator\Integrations\Optinmonster;

use Uncanny_Automator\App\Recipe_Runner\Exceptions\Action_Error_Exception;
use Uncanny_Automator\Recipe\Action;
use Uncanny_Automator\Recipe_Manifest;

/**
 * Class OPTINMONSTER_SHOW_CAMPAIGN
 *
 * "Show a campaign". The action sends the campaign's slug to the visitor's browser as a cookie, and the script
 * this class puts on the front end opens the campaign when it finds the cookie.
 *
 * A cookie travels in the response's headers, so the campaign reaches the visitor only when the recipe runs
 * before the response goes out.
 *
 * @property Optinmonster_Helpers $item_helpers
 *
 * @package Uncanny_Automator
 */
class OPTINMONSTER_SHOW_CAMPAIGN extends Action {

	/**
	 * Set up the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'OPTINMONSTER' );
		$this->set_action_code( 'SHOW_CAMPAIGN' );
		$this->set_action_meta( 'CAMPAIGN' );
		$this->set_requires_user( false );

		$this->set_sentence(
			sprintf(
				/* translators: %1$s: the campaign */
				esc_html_x( 'Show {{a campaign:%1$s}}', 'OptinMonster', 'uncanny-automator' ),
				$this->get_action_meta()
			)
		);

		$this->set_readable_sentence(
			esc_html_x( 'Show {{a campaign}}', 'OptinMonster', 'uncanny-automator' )
		);

		$this->set_plugin_details(
			array(
				'plugin_file'       => 'optinmonster/optin-monster-wp-api.php',
				'plugin_name'       => 'OptinMonster',
				'distribution_type' => 'wp_org',
			)
		);
	}

	/**
	 * Whether the OptinMonster plugin, which lists the campaigns and opens them on the page, is loaded.
	 *
	 * @return bool|null
	 */
	protected function is_plugin_compatible(): ?bool {
		return class_exists( 'OMAPI' );
	}

	/**
	 * The campaign to show.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function options() {
		return array(
			array(
				'input_type'            => 'select',
				'option_code'           => $this->get_action_meta(),
				'label'                 => esc_html_x( 'Campaign', 'OptinMonster', 'uncanny-automator' ),
				'description'           => esc_html_x( 'Inline campaigns are not supported as they are always displayed.', 'OptinMonster', 'uncanny-automator' ),
				'required'              => true,
				'supports_custom_value' => false,
				'options'               => array(),
				'remote_data'           => $this->item_helpers->remote_data_load_config( 'campaigns_strict' ),
			),
		);
	}

	/**
	 * Send the picked campaign to the visitor's browser.
	 *
	 * @param int   $user_id     The user.
	 * @param array $action_data The action.
	 * @param int   $recipe_id   The recipe.
	 * @param array $args        The run's arguments.
	 * @param array $parsed      The field values.
	 *
	 * @return bool
	 *
	 * @throws Action_Error_Exception When the campaign is not active, or the response has already gone out.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		$campaign = sanitize_text_field( $parsed[ $this->get_action_meta() ] ?? '' );

		if ( ! $this->item_helpers->campaign_is_active( $campaign ) ) {
			throw Action_Error_Exception::validation_failed( esc_html_x( 'The campaign is not active', 'OptinMonster', 'uncanny-automator' ) );
		}

		if ( $this->are_headers_sent() ) {
			throw Action_Error_Exception::execution_failed( esc_html_x( 'The campaign was not shown. The page had already been sent to the visitor when this action ran.', 'OptinMonster', 'uncanny-automator' ) );
		}

		$this->set_cookie( 'ua_show_campaign', $campaign, time() + 30 * DAY_IN_SECONDS );

		return true;
	}

	/**
	 * Put the script that opens the campaign on the front end, while a live recipe shows one and the
	 * OptinMonster plugin is there to open it.
	 *
	 * @return void
	 */
	public static function enqueue_script() {

		if ( is_admin() || ! class_exists( 'OMAPI' ) ) {
			return;
		}

		if ( ! Recipe_Manifest::get_instance()->is_code_active( 'OPTINMONSTER_SHOW_CAMPAIGN' ) ) {
			return;
		}

		wp_enqueue_script( 'automator-optinmonster', plugin_dir_url( __DIR__ ) . 'scripts/show-campaign.js', array( 'jquery' ), AUTOMATOR_PLUGIN_VERSION, true );
	}

	/**
	 * Whether the response's headers have gone out. A seam for tests: the test process has sent its own.
	 *
	 * @return bool
	 */
	protected function are_headers_sent(): bool {
		return headers_sent();
	}

	/**
	 * Send a cookie for the whole site. A seam for tests: the test process has no response to carry one.
	 *
	 * @param string $name    The cookie's name.
	 * @param string $value   Its value.
	 * @param int    $expires When it expires.
	 *
	 * @return void
	 */
	protected function set_cookie( string $name, string $value, int $expires ): void {
		setcookie( $name, $value, $expires, '/' );
	}
}
