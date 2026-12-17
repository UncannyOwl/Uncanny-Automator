<?php
/**
 * Google Forms Integration
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Google_Forms;

use Uncanny_Automator\App_Integrations\App_Integration;
use Uncanny_Automator\Services\Recipe\Action\Token\Readable_Field_Values;

/**
 * Class Google_Forms_Integration
 *
 * Google Forms on the Automator App Platform's `/v3/google-forms` routes. The
 * site holds no Google token: the platform keeps the Google account, which
 * Google Forms shares with Google Drive, Docs and Slides, and the account
 * reaches only the forms picked on a settings page or made by a recipe
 * (`drive.file`). Its triggers, "{{A form}} receives a response", "A response
 * to {{a form}} is updated" and "{{A form}} is updated", are delivered by the
 * platform, which reads each watched form's responses and the form itself.
 *
 * @package Uncanny_Automator\Integrations\Google_Forms
 *
 * @since 8.3.0
 */
class Google_Forms_Integration extends App_Integration {

	/**
	 * Get the integration configuration.
	 *
	 * The platform's slug for the app is `google_forms`; its routes live under
	 * `v3/google-forms`.
	 *
	 * @return array
	 */
	public static function get_config() {
		return array(
			'integration'   => 'GOOGLE_FORMS',
			'name'          => 'Google Forms',
			'api_endpoint'  => 'v3/google-forms',
			'settings_id'   => 'google-forms',
			'platform_slug' => 'google_forms',
		);
	}

	/**
	 * Setup the integration.
	 *
	 * @return void
	 */
	protected function setup() {
		$this->helpers = new Google_Forms_App_Helpers( self::get_config() );
		$this->set_icon_url( plugin_dir_url( __FILE__ ) . 'img/google-forms-icon.svg' );
		$this->setup_app_integration( self::get_config() );

		$this->set_developer_name( 'Google' );
		$this->set_integration_type( 'app' );
		$this->set_distribution_type( 'saas' );
	}

	/**
	 * Hooks a run needs whichever parts load: the actions' field tokens read
	 * as the names the builder saved. A targeted run calls this and skips load().
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	protected function load_shared_hooks() {
		( new Readable_Field_Values( 'GOOGLE_FORMS' ) )->register_hooks();
	}

	/**
	 * Load the integration components.
	 *
	 * @return void
	 */
	public function load() {
		$this->load_shared_hooks();

		new Google_Forms_Settings( $this->dependencies, $this->get_settings_config() );

		new Google_Forms_Create_Form( $this->dependencies );
		new Google_Forms_Create_Form_From_Template( $this->dependencies );
		new Google_Forms_Set_Form_Status( $this->dependencies );
		new Google_Forms_Add_Question( $this->dependencies );
		new Google_Forms_Update_Form( $this->dependencies );
		new Google_Forms_Update_Question( $this->dependencies );
		new Google_Forms_Delete_Question( $this->dependencies );

		// The triggers.
		new Google_Forms_Response_Received( $this->dependencies );
		new Google_Forms_Response_Updated( $this->dependencies );
		new Google_Forms_Form_Changed( $this->dependencies );
	}

	/**
	 * Register hooks: turns each event the platform delivers into its
	 * trigger's hook, keeps the platform's list of watched forms equal to the
	 * live triggers, and reads a response trigger's form's questions when it is
	 * saved, for its tokens.
	 *
	 * @since 8.3.0
	 *
	 * @return void
	 */
	protected function register_hooks() {
		( new Google_Forms_Event_Fanout() )->register();
		( new Google_Forms_Trigger_Intent() )->register();
		( new Google_Forms_Form_Questions( $this->helpers ) )->register();
	}

	/**
	 * Whether the site holds a Google Forms connection: a stored connection id
	 * is a row the platform knows.
	 *
	 * @return bool
	 */
	protected function is_app_connected() {
		try {
			$credentials = $this->helpers->get_credentials();

			return ! empty( $credentials['connection_id'] );
		} catch ( \Exception $e ) {
			return false;
		}
	}
}
