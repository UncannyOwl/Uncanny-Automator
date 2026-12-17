<?php
namespace Uncanny_Automator\Integrations\Google_Contacts;

use Exception;
use Uncanny_Automator\App_Integrations\Google_Created_Item_Log;

/**
 * @property Google_Contacts_Helpers $helpers
 * @property Google_Contacts_Api_Caller $api
 *
 * @since 5.2
 */
class CONTACT_GROUP_CREATE extends \Uncanny_Automator\Recipe\App_Action {

	use Google_Created_Item_Log;

	/**
	 * Setups the action.
	 *
	 * @return void
	 */
	protected function setup_action() {

		$this->set_integration( 'GOOGLE_CONTACTS' );
		$this->set_action_code( 'GOOGLE_CONTACTS_CONTACT_GROUP_CREATE' );
		$this->set_action_meta( 'GOOGLE_CONTACTS_CONTACT_GROUP_CREATE_META' );
		$this->set_requires_user( false );
		$this->set_sentence(
			sprintf(
				/* translators: Action sentence */
				esc_attr_x(
					'Create {{a label:%1$s}}',
					'Google Contacts',
					'uncanny-automator'
				),
				$this->get_action_meta(),
				'GROUP:' . $this->get_action_meta()
			)
		);
		$this->set_readable_sentence( esc_attr_x( 'Create {{a label}}', 'Google Contacts', 'uncanny-automator' ) );
	}

	/**
	 * Setups the options.
	 *
	 * @return mixed[]
	 */
	public function options() {

		$label = array(
			'option_code' => $this->get_action_meta(),
			'input_type'  => 'text',
			'label'       => esc_html_x( 'Label', 'Google Contacts', 'uncanny-automator' ),
			'required'    => true,
		);

		return array( $label );
	}

	/**
	 * Setups the action's process callback.
	 *
	 * @param int $user_id
	 * @param mixed[] $action_data
	 * @param int $recipe_id
	 * @param mixed[] $args
	 * @param array{FIELDS:string,EMAIL:string} $parsed
	 *
	 * @throws \Exception
	 *
	 * @return bool True if the action is successful. Returns false, otherwise.
	 */
	protected function process_action( $user_id, $action_data, $recipe_id, $args, $parsed ) {

		try {

			$body = array(
				'action' => 'label_create',
				'label'  => $parsed[ $this->get_action_meta() ], // No need to sanitize as Google handles special characters well.
			);

			// Use injected API instance
			$response = $this->api->api_request( $body, $action_data );
			$group    = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : array();

			$this->log_created(
				array(
					'LABEL_NAME' => $group['name'] ?? '',
					'LABEL_ID'   => $group['resourceName'] ?? '',
				),
				array(
					'LABEL_NAME' => esc_html_x( 'Label name', 'Google Contacts', 'uncanny-automator' ),
					'LABEL_ID'   => esc_html_x( 'Label ID', 'Google Contacts', 'uncanny-automator' ),
				)
			);

		} catch ( \Exception $e ) {

			$this->add_log_error( $e->getMessage() );

			return false;

		}

		return true;
	}
}
