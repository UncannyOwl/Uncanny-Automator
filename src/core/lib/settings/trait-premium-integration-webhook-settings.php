<?php
namespace Uncanny_Automator\Settings;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Local_Site_Status;
use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Failure_Message;

/**
 * Trait for common premium integration webhook settings patterns.
 * Intended to be used in the settings view of premium integrations.
 *
 * @package Uncanny_Automator\Settings
 *
 * @property App_Webhooks $webhooks - Extended App_Webhooks class for integration specific webhook settings
 */
trait Premium_Integration_Webhook_Settings {

	/**
	 * Register the webhooks enabled toggle as a form option.
	 * - The webhook key is stored by App_Webhooks and never posted from the form;
	 *   registering it here would overwrite it with the default on every save.
	 *
	 * @return void
	 */
	public function register_webhook_options() {
		$this->register_option( $this->webhooks->get_webhooks_enabled_option_name() );
	}

	/**
	 * Enable webhook switch
	 *
	 * @return void
	 */
	public function output_enable_webhook_switch( $label = '', $id = '' ) {
		$label       = $label ? $label : esc_attr_x( 'Enable triggers', 'Integration settings', 'uncanny-automator' );
		$id          = $id ? $id : $this->webhooks->get_webhooks_enabled_option_name();
		$unavailable = $this->platform_triggers_unavailable();

		// L247 — triggers the platform delivers cannot be on at a local site:
		// the switch is shown off and disabled, whatever is stored.
		$checked = $unavailable ? false : automator_get_option( $id, false );

		// Output the enable webhook switch.
		$this->output_switch(
			array(
				'id'                 => esc_attr( $id ),
				'name'               => esc_attr( $id ),
				'label-on'           => esc_attr( $label ),
				'label-off'          => esc_attr( $label ),
				'checked'            => $checked,
				'disabled'           => $unavailable,
				'data-state-control' => 'webhook-enabled',
				'data-save-action'   => $this->switch_saves_on_toggle() ? 'toggle_triggers' : '',
			)
		);

		$this->output_platform_triggers_unavailable_notice();
	}

	/**
	 * Whether Enable triggers saves the moment it is toggled ({@see self::handle_toggle_triggers()}), with no Save
	 * settings click. Off by default; a page opts in.
	 *
	 * @since 8.3.0
	 *
	 * @return bool
	 */
	protected function switch_saves_on_toggle() {
		return false;
	}

	/**
	 * Enable triggers, toggled: the switch alone is saved, through the page's own save checks
	 * (`before_save_settings()`) and the switch's registered sanitizing, and the page reloads to draw what the switch
	 * shows or hides. A refusal throws its sentence, nothing is saved, and the switch turns back.
	 *
	 * The settings route reaches every public `handle_*` method of every page, so a page whose switch is saved with
	 * Save settings ({@see self::switch_saves_on_toggle()} false), or that doesn't offer the switch now (not
	 * registered), refuses the action.
	 *
	 * @since 8.3.0
	 *
	 * @param array $response The response so far.
	 * @param array $data     The posted data.
	 *
	 * @return array
	 * @throws Exception When the page takes no toggle, or the save checks refuse the change.
	 */
	public function handle_toggle_triggers( $response = array(), $data = array() ) {
		$option = $this->webhooks->get_webhooks_enabled_option_name();

		if ( ! $this->switch_saves_on_toggle() || ! isset( $this->options[ $option ] ) ) {
			throw new \Exception( esc_html_x( 'Requested action is not supported by this integration', 'Integration settings', 'uncanny-automator' ) );
		}

		$response = $this->before_save_settings( $response, $data );
		$this->store_registered_options( array( $option => $this->get_data_option( $option, $data ) ) );

		// A reload never shows a response alert: keep it for the reloaded page.
		if ( ! empty( $response['alert'] ) ) {
			$this->register_alert( $response['alert'] );
			unset( $response['alert'] );
		}
		$response['reload'] = true;

		return $response;
	}

	/**
	 * Whether this integration's triggers cannot be on here: the Automator
	 * platform delivers them ({@see \Uncanny_Automator\App_Integrations\App_Webhooks::is_platform_delivered()})
	 * and this site is LOCAL ({@see Local_Site_Status}, L247), so nothing it
	 * subscribes to would ever reach it.
	 *
	 * @since 8.0.0
	 *
	 * @return bool
	 */
	protected function platform_triggers_unavailable() {

		if ( ! isset( $this->webhooks ) || ! is_object( $this->webhooks ) || ! method_exists( $this->webhooks, 'is_platform_delivered' ) ) {
			return false;
		}

		return $this->webhooks->is_platform_delivered() && ( new Local_Site_Status() )->is_local();
	}

	/**
	 * The one sentence a local site's platform-delivered trigger controls show
	 * ({@see Platform_Failure_Message::local_site()}) — beside the triggers
	 * switch, and on any other screen where the admin turns an app's
	 * subscription on (Facebook Lead Ads' connected pages). Renders nothing
	 * unless {@see self::platform_triggers_unavailable()}.
	 *
	 * @since 8.0.0
	 *
	 * @return void
	 */
	public function output_platform_triggers_unavailable_notice() {

		if ( ! $this->platform_triggers_unavailable() ) {
			return;
		}

		$this->alert_html(
			array(
				'type'    => 'warning',
				'content' => Platform_Failure_Message::local_site()->text(),
			)
		);
	}

	/**
	 * Output webhook configuration instructions with flexible content structure.
	 *
	 * @param array $config Configuration array:
	 *  @property string heading Alert heading
	 *  @property array sections Array of content sections
	 *  @property string class Alert class
	 *
	 * @return void - Outputs the alert HTML
	 */
	protected function output_webhook_instructions( $config ) {
		$defaults = array(
			'heading'  => esc_attr_x( 'Setup instructions', 'Integration settings', 'uncanny-automator' ),
			'sections' => array(),
			'class'    => 'uap-spacing-top',
		);

		$config = wp_parse_args( $config, $defaults );

		?>
		<uas-alert heading="<?php echo esc_attr( $config['heading'] ); ?>" class="<?php echo esc_attr( $config['class'] ); ?>">
			<?php foreach ( $config['sections'] as $section ) : ?>
				<?php $this->output_webhook_section( $section ); ?>
			<?php endforeach; ?>
		</uas-alert>
		<?php
	}

	/**
	 * Output a single webhook instruction section.
	 *
	 * @param array $section Section configuration
	 *
	 * @property string type Section type
	 * @property string content Section content
	 * @property array config Section configuration
	 * @property string action Section action
	 * @property string label Section label
	 *
	 * @return void - Outputs the section HTML
	 */
	protected function output_webhook_section( $section ) {
		$type = $section['type'] ?? 'text';

		switch ( $type ) {
			case 'text':
				echo '<p>' . wp_kses( $section['content'], $this->filter_content_kses_args() ) . '</p>';
				break;

			case 'field':
				$this->text_input_html( $section['config'] );
				break;

			case 'button':
				$this->output_action_button(
					$section['action'],
					$section['label'],
					$section['args'] ?? array()
				);
				break;

			case 'steps':
				echo '<ol class="uap-spacing-top uap-spacing-top--small uap-spacing-bottom uap-spacing-bottom--none">';
				foreach ( $section['items'] as $step ) {
					echo '<li>' . wp_kses( $step, $this->filter_content_kses_args() ) . '</li>';
				}
				echo '</ol>';
				break;
		}
	}

	/**
	 * Get standardized webhook regeneration button configuration.
	 *
	 * @param array $args Optional arguments to customize the button:
	 *  @property string label Custom button label
	 *  @property string confirm_heading Custom confirmation heading
	 *  @property string confirm_content Custom confirmation message
	 *  @property string action Custom action label (defaults to 'webhook_url_regeneration')
	 *  @property array args Additional button arguments
	 *  @property string integration_id Integration ID override for the button
	 *
	 * @return array Button configuration array for use in sections
	 */
	protected function get_webhook_regeneration_button( $args = array() ) {
		$defaults = array(
			'label'           => esc_attr_x( 'Regenerate webhook URL', 'Integration settings', 'uncanny-automator' ),
			'confirm_heading' => esc_attr_x( 'Regenerate webhook URL', 'Integration settings', 'uncanny-automator' ),
			'confirm_content' => esc_attr_x( 'Regenerating the URL will prevent triggers from working until the new webhook URL is set in your external configuration.', 'Integration settings', 'uncanny-automator' ),
			'confirm_button'  => esc_attr_x( 'Continue', 'Integration settings', 'uncanny-automator' ),
			'action'          => 'webhook_url_regeneration',
			'args'            => array(),
			'integration_id'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		// Add integration-id to button args if provided
		$button_args = array_merge(
			array(
				'size'    => 'small',
				'color'   => 'secondary',
				'class'   => 'uap-spacing-top',
				'icon'    => 'rotate',
				'confirm' => array(
					'heading' => $args['confirm_heading'],
					'content' => $args['confirm_content'],
					'button'  => $args['confirm_button'],
				),
			),
			$args['args']
		);

		// Add integration-id if provided
		if ( ! empty( $args['integration_id'] ) ) {
			$button_args['integration-id'] = $args['integration_id'];
		}

		return array(
			'type'   => 'button',
			'action' => $args['action'],
			'label'  => $args['label'],
			'args'   => $button_args,
		);
	}

	/**
	 * Output the webhook details.
	 *
	 * @return void
	 */
	public function output_webhook_details() {
		// Output the webhook details.
	}

	/**
	 * Output webhook settings with switch and conditional content
	 * This is the main method that extending classes should call in their output_main_connected_content()
	 *
	 * @param string $label Optional custom label for the switch
	 * @param string $id Optional custom ID for the switch
	 * @return void
	 */
	public function output_webhook_settings( $label = '', $id = '' ) {
		// Output the enable webhook switch
		$this->output_enable_webhook_switch( $label, $id );

		// Output the webhook details section
		$this->output_webhook_details_section();
	}

	/**
	 * Output webhook details wrapped in app integration section
	 *
	 * @return void
	 */
	public function output_webhook_details_section() {
		// Start output buffering to capture the webhook details content
		ob_start();
		$this->output_webhook_content();
		$content = ob_get_clean();

		// Output the section with the captured content
		$this->output_app_integration_section(
			array(
				'id'           => $this->webhooks->get_webhooks_enabled_option_name() . '-details-section',
				'section-type' => 'webhook-details',
				'state'        => 'webhook-enabled',
				'show-when'    => '1',
				'content'      => $content,
			)
		);
	}

	/**
	 * Output the webhook content (to be overridden by extending classes)
	 * This is the method that extending classes should override to provide their specific webhook content
	 *
	 * @return void
	 */
	public function output_webhook_content() {
		// Default implementation - extending classes should override this
		// This provides a basic webhook instructions template
		$this->output_webhook_instructions(
			array(
				'sections' => array(
					array(
						'type'    => 'text',
						'content' => sprintf(
							// translators: %s is the integration name
							esc_html_x( 'To enable %s triggers, please configure webhooks in your external account.', 'Integration settings', 'uncanny-automator' ),
							esc_html( $this->get_name() )
						),
					),
				),
			)
		);
	}

	/**
	 * Register webhook-specific settings hooks.
	 *
	 * @return void
	 */
	public function register_webhook_hooks() {
		// Register webhook options for deletion before handle_disconnect() deletes registered options.
		add_filter(
			'automator_before_disconnect_' . $this->get_id(),
			array( $this, 'before_disconnect_webhook_cleanup' ),
			10,
			3
		);
	}

	/**
	 * Handle webhook URL regeneration
	 * Common implementation for regenerating webhook keys
	 *
	 * @param array $response Current response
	 * @param array $data Posted data
	 *
	 * @return array
	 */
	protected function handle_webhook_url_regeneration( $response = array(), $data = array() ) {
		$this->webhooks->regenerate_webhook_key();
		$this->register_success_alert(
			sprintf(
				// translators: %s is the integration name
				esc_html_x( 'Webhook URL regenerated successfully for %s.', 'Integration settings', 'uncanny-automator' ),
				esc_html( $this->get_name() )
			)
		);
		$response['reload'] = true;
		return $response;
	}

	/**
	 * Handle webhook status changes before save
	 * Common implementation for webhook enable/disable status changes
	 *
	 * @param array $response Current response
	 * @param array $data Posted data
	 *
	 * @return array
	 */
	protected function handle_webhook_status_before_save( $response = array(), $data = array() ) {
		// Get current and posted values
		$current_webhook_enabled = (bool) $this->webhooks->get_webhooks_enabled_status();
		$posted_webhook_enabled  = (bool) $this->get_data_option( $this->webhooks->get_webhooks_enabled_option_name(), $data );

		// Case 1: First time enabling webhooks.
		if ( empty( $current_webhook_enabled ) && ! empty( $posted_webhook_enabled ) ) {
			$response['alert'] = $this->get_success_alert(
				sprintf(
					// translators: %s is the integration name
					esc_html_x( '%s triggers are now enabled.', 'Integration settings', 'uncanny-automator' ),
					esc_html( $this->get_name() )
				)
			);
		}

		// Case 2: Webhook enabled, but now disabled
		if ( ! empty( $current_webhook_enabled ) && ! $posted_webhook_enabled ) {
			$response['alert'] = $this->get_warning_alert(
				sprintf(
					// translators: %s is the integration name
					esc_html_x( '%s triggers are now disabled.', 'Integration settings', 'uncanny-automator' ),
					esc_html( $this->get_name() )
				)
			);
		}

		// Case 3: No change
		if ( $current_webhook_enabled === $posted_webhook_enabled ) {
			$response['alert'] = $this->get_info_alert(
				sprintf(
					// translators: %s is the integration name
					esc_html_x( 'No changes were made to the %s triggers settings.', 'Integration settings', 'uncanny-automator' ),
					esc_html( $this->get_name() )
				)
			);
		}

		return $response;
	}

	/**
	 * Register the webhook options for deletion during disconnect.
	 * - Runs on automator_before_disconnect_{id}, ahead of delete_all_registered_options().
	 *
	 * @param array $response The current response array
	 * @param array $data The posted data
	 * @param object $base_settings_object The base settings object
	 *
	 * @return array Unmodified response array
	 */
	public function before_disconnect_webhook_cleanup( $response, $data, $base_settings_object ) {
		// Collect all webhook options using webhook abstract getters.
		$webhook_options = array_filter(
			array(
				$this->webhooks->get_webhooks_enabled_option_name(),
				$this->webhooks->get_webhook_key_option_name(),
			)
		);

		// Register each webhook option for deletion.
		if ( ! empty( $webhook_options ) ) {
			foreach ( $webhook_options as $option_name ) {
				$base_settings_object->register_option( $option_name );
			}
		}

		return $response;
	}
}