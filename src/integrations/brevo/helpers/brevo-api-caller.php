<?php

namespace Uncanny_Automator\Integrations\Brevo;

use Uncanny_Automator\App\Infrastructure\Automator_Platform\Platform_Error_Exception;
use Uncanny_Automator\App_Integrations\App_V3_Route_Caller;
use Exception;

/**
 * Class Brevo_Api_Caller
 *
 * @package Uncanny_Automator
 *
 * Each call goes where Brevo_Route says (core's App_V3_Route_Caller):
 * `/v3/brevo/<route>` on the site's platform connection, or `/v2/brevo` with
 * the site's `/v2` key while its take-over has not landed or the off-switch
 * sends it back. The route is decided once per call. Every `/v2` action is a
 * `/v3` route of the same name, and its body less `action` is the `/v3` body.
 *
 * @property Brevo_App_Helpers $helpers
 */
class Brevo_Api_Caller extends App_V3_Route_Caller {

	/** Where the calls go with the site's `/v2` key. */
	const V2_ENDPOINT = 'v2/brevo';

	/** Where the calls go on the site's platform connection. */
	const V3_ENDPOINT = 'v3/brevo';

	/**
	 * Set the properties.
	 *
	 * @return void
	 */
	public function set_properties() {
		// Override the default credential request key until migration to vault.
		$this->set_credential_request_key( 'api-key' );
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v2_endpoint(): string {
		return self::V2_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function v3_endpoint(): string {
		return self::V3_ENDPOINT;
	}

	/**
	 * @since 8.3.0
	 *
	 * @return string
	 */
	protected function helpers_class(): string {
		return Brevo_App_Helpers::class;
	}

	/**
	 * The account Brevo names: its company and the account email, read on the route the call takes. The gate that
	 * deletes the `/v2` key compares it on both paths ({@see Brevo_Local_Token}).
	 *
	 * @since 8.3.0
	 *
	 * @return array{company: string, email: string}
	 * @throws Exception When Brevo, or the platform, refuses the read.
	 */
	public function read_account() {
		$response = $this->api_request( 'get_account' );
		$data     = is_array( $response['data'] ?? null ) ? $response['data'] : array();

		return array(
			'company' => is_string( $data['companyName'] ?? null ) ? $data['companyName'] : '',
			'email'   => is_string( $data['email'] ?? null ) ? $data['email'] : '',
		);
	}

	/**
	 * Get account info.
	 *
	 * @param  array $account - Default account data.
	 *
	 * @return array
	 */
	public function get_account_info( $account ) {

		// The route the call goes on decides how an IP block is read.
		$on_v3 = $this->on_v3();

		// Get account from API.
		try {
			$response = $this->api_request( 'get_account' );
		} catch ( Exception $e ) {
			$error_message = $e->getMessage();

			// Brevo blocks the platform's IP address.
			if ( self::is_address_refusal( $e, $on_v3 ) ) {
				$account['error'] = 'unauthorized-ip';
				return $account;
			}

			$account['error'] = ! empty( $error_message ) ? $error_message : esc_html_x( 'Brevo API Error', 'Brevo', 'uncanny-automator' );
			return $account;
		}

		// Success.
		if ( ! empty( $response['data']['companyName'] ) ) {
			$account['company'] = $response['data']['companyName'];
			$account['email']   = $response['data']['email'];
			$account['status']  = 'success';
		}

		// Check for invalid key.
		if ( ! empty( $response['data']['code'] ) ) {
			if ( 'unauthorized' === $response['data']['code'] ) {
				$account['status'] = '';
				// Check if error is in regards to IP address.
				$account['error'] = self::names_unrecognised_address( (string) ( $response['data']['error'] ?? '' ) )
					? 'unauthorized-ip'
					: $this->helpers->get_invalid_key_message() . $this->helpers->get_credentials();
			}
		}

		return $account;
	}

	/**
	 * Whether a failed call is Brevo blocking the platform's IP address. On `/v3` the platform says so by the reason
	 * `vendor_address_refused` on every answer to it; its words are never read to decide, and an answer without that
	 * reason (Brevo down, a key Brevo refused for another reason) is no IP block. On `/v2` Brevo's own words name the
	 * address `unrecognised`.
	 *
	 * @since 8.3.0
	 *
	 * @param \Throwable $error The failure.
	 * @param bool       $on_v3 Whether the call went on `/v3`.
	 *
	 * @return bool
	 */
	public static function is_address_refusal( \Throwable $error, $on_v3 = false ) {
		if ( ! $on_v3 ) {
			return self::names_unrecognised_address( $error->getMessage() );
		}

		for ( $cause = $error; null !== $cause; $cause = $cause->getPrevious() ) {
			if ( $cause instanceof Platform_Error_Exception ) {
				return 'vendor_address_refused' === $cause->failure()->reason();
			}
		}

		return false;
	}

	/**
	 * Whether Brevo's words name an unrecognised address, in either spelling: the `/v2` reading only.
	 *
	 * @param string $words Brevo's words, as a `/v2` answer carries them.
	 *
	 * @return bool
	 */
	private static function names_unrecognised_address( $words ) {
		return false !== stripos( $words, 'unrecognised' ) || false !== stripos( $words, 'unrecognized' );
	}

	/**
	 * Get Contact.
	 *
	 * @param  mixed (ID, Email or SMS) $identifier
	 *
	 * @return array
	 */
	public function get_contact( $identifier ) {
		$body = array(
			'action'     => 'get_contact',
			'identifier' => $identifier,
		);

		// A lookup, not the action's own call: on /v3 a call without action data is logged under the bound action, and
		// Resend replays an action's first logged call, so the lookup is sent with no action bound.
		$owner = $this->set_owner_action( null );
		try {
			$response = $this->api_request( $body, null, array( 'exclude_error_check' => true ) );
		} finally {
			$this->set_owner_action( $owner );
		}

		return ! empty( $response['data']['id'] ) ? $response['data'] : false;
	}

	/**
	 * Create contact.
	 *
	 * @param  string $email
	 * @param  array $attributes
	 * @param  bool $update_enabled
	 * @param  array $action_data
	 *
	 * @return array
	 */
	public function create_contact( $email, $attributes, $update_enabled, $action_data ) {

		$contact = array(
			'attributes'    => $attributes,
			'updateEnabled' => $update_enabled ? true : false,
			'email'         => $email,
		);

		if ( empty( $contact['attributes'] ) ) {
			unset( $contact['attributes'] );
		}

		$body = array(
			'action'  => 'create_contact',
			'contact' => wp_json_encode( $contact ),
		);

		$response = $this->api_request( $body, $action_data );

		return $response;
	}

	/**
	 * Create contact with double optin.
	 *
	 * @param  string $email
	 * @param  array $attributes
	 * @param  int $template_id
	 * @param  string $redirect_url
	 * @param  int $list_id
	 * @param  bool $update_enabled
	 */
	public function create_contact_with_double_optin( $email, $attributes, $template_id, $redirect_url, $list_id, $update_existing, $action_data ) {

		// Check if contact exists.
		$contact = $this->get_contact( $email );
		if ( ! empty( $contact ) ) {
			if ( ! $update_existing ) {
				throw new Exception(
					esc_html_x( 'Contact with that email already exists', 'Brevo', 'uncanny-automator' )
				);
			}
			// TODO REVIEW - could compare attributes and update only if needed.
			return $this->create_contact( $email, $attributes, $update_existing, $action_data );
		}

		// Create contact DOI.
		$body = array(
			'action'  => 'create_contact_with_doi',
			'contact' => wp_json_encode(
				array(
					'attributes'     => $attributes,
					'email'          => $email,
					'templateId'     => (int) $template_id,
					'redirectionUrl' => $redirect_url,
					'includeListIds' => array( (int) $list_id ),
				)
			),
		);

		return $this->api_request( $body, $action_data );
	}

	/**
	 * Delete contact.
	 *
	 * @param  string $email
	 *
	 * @return array
	 */
	public function delete_contact( $email, $action_data ) {

		$body = array(
			'action'     => 'delete_contact',
			'identifier' => $email,
		);

		$response = $this->api_request( $body, $action_data );

		return $response;
	}

	/**
	 * Add contact to list.
	 *
	 * @param  string $email
	 * @param  int $list_id
	 *
	 * @return array
	 */
	public function add_contact_to_list( $email, $list_id, $action_data ) {

		$emails = array( 'emails' => array( $email ) );

		$body = array(
			'action'      => 'add_contact_to_list',
			'identifiers' => wp_json_encode( $emails ),
			'list_id'     => (int) $list_id,
		);

		$response = $this->api_request( $body, $action_data );

		return $response;
	}

	/**
	 * Remove contact from list.
	 *
	 * @param  string $email
	 * @param  int $list_id
	 *
	 * @return array
	 */
	public function remove_contact_from_list( $email, $list_id, $action_data ) {

		$emails = array( 'emails' => array( $email ) );

		$body = array(
			'action'      => 'remove_contact_from_list',
			'identifiers' => wp_json_encode( $emails ),
			'list_id'     => (int) $list_id,
		);

		$response = $this->api_request( $body, $action_data );

		return $response;
	}

	/**
	 * Get contact attributes.
	 *
	 * @param bool $force_refresh When true, bypasses the cache and re-fetches from the API.
	 *
	 * @return array
	 */
	public function get_contact_attributes( $force_refresh = false ) {

		if ( ! $force_refresh ) {
			$cached = $this->helpers->get_app_option( $this->helpers->get_option_key( 'attributes' ) );
			if ( ! empty( $cached['data'] ) && ! $cached['refresh'] ) {
				return $cached['data'];
			}
		}

		try {
			$response = $this->api_request( 'get_contact_attributes' );

			if ( ! isset( $response['data']['attributes'] ) ) {
				throw new Exception(
					esc_html_x( 'No attributes were returned from the API', 'Brevo API', 'uncanny-automator' )
				);
			}
		} catch ( Exception $e ) {
			automator_log( $e->getMessage(), 'Brevo::get_contact_attributes Error', true, 'brevo' );
			return false;
		}

		$defaults   = array( 'FIRSTNAME', 'LASTNAME', 'SMS', 'DOUBLE_OPT-IN', 'OPT_IN' );
		$attributes = array();
		foreach ( $response['data']['attributes'] as $attribute ) {
			// Add check for Multi-Choice and Category ( enumeration ) select options.
			$type     = $attribute['type'] ?? '';
			$type     = empty( $type ) && isset( $attribute['enumeration'] ) ? 'select' : $type;
			$multiple = 'multiple-choice' === $type;
			$type     = $multiple ? 'select' : $type;
			$options  = false;

			if ( 'global' === $attribute['category'] || ! empty( $attribute['calculatedValue'] ) || empty( $type ) ) {
				continue;
			}
			if ( in_array( $attribute['name'], $defaults, true ) ) {
				// Ignore default attributes.
				continue;
			}

			if ( 'float' === $type || 'id' === $type ) {
				$type = 'number';
			}
			if ( 'boolean' === $type ) {
				$type = 'checkbox';
			}
			if ( 'select' === $type ) {
				$options = $multiple ? $attribute['multiCategoryOptions'] : $attribute['enumeration'];
			}

			$attributes[] = array(
				'value'    => $attribute['name'],
				'text'     => $attribute['name'],
				'type'     => $type,
				'options'  => $options,
				'multiple' => $multiple,
			);
		}

		usort(
			$attributes,
			function ( $a, $b ) {
				return strcmp( $a['text'], $b['text'] );
			}
		);

		$this->helpers->save_app_option( $this->helpers->get_option_key( 'attributes' ), $attributes );

		return $attributes;
	}

	/**
	 * Fetch raw writable Brevo contact attributes.
	 *
	 * Returns the unmodified Brevo attribute objects (name, category, type, enumeration,
	 * multiCategoryOptions, ...) filtered only to writable entries — i.e. excluding
	 * global / calculatedValue / type-less entries. Unlike get_contact_attributes(), this
	 * keeps the language-localized default attributes (FIRSTNAME / VORNAME / PRENOM / SMS
	 * / …) so the new transposed repeater can render an input per attribute.
	 *
	 * @param bool $force_refresh When true, bypasses the cache and re-fetches from the API.
	 *
	 * @return array Raw Brevo attribute objects, or false on API error.
	 */
	public function fetch_raw_contact_attributes( $force_refresh = false ) {

		if ( ! $force_refresh ) {
			$cached = $this->helpers->get_app_option( $this->helpers->get_option_key( 'attributes_raw' ) );
			if ( ! empty( $cached['data'] ) && ! $cached['refresh'] ) {
				return $cached['data'];
			}
		}

		try {
			$response = $this->api_request( 'get_contact_attributes' );

			if ( ! isset( $response['data']['attributes'] ) ) {
				throw new Exception(
					esc_html_x( 'No attributes were returned from the API', 'Brevo API', 'uncanny-automator' )
				);
			}
		} catch ( Exception $e ) {
			automator_log( $e->getMessage(), 'Brevo::fetch_raw_contact_attributes Error', true, 'brevo' );
			return false;
		}

		// Brevo's internal consent-tracking attribute names are English-coded and
		// stable across all account languages (unlike FIRSTNAME → VORNAME / PRENOM).
		// Exclude them from the manual-attributes repeater — DOUBLE_OPT-IN is
		// maintained by Brevo's own DOI flow; OPT_IN is set by external sign-up
		// integrations. Recipe authors who want to gate DOI should use this
		// action's dedicated Double-opt-in fields.
		$system_excluded = array( 'DOUBLE_OPT-IN', 'OPT_IN' );

		$writable = array();
		foreach ( $response['data']['attributes'] as $attribute ) {
			// Skip system-managed attributes (cannot be set via API).
			if ( 'global' === ( $attribute['category'] ?? '' ) || ! empty( $attribute['calculatedValue'] ) ) {
				continue;
			}
			if ( in_array( $attribute['name'] ?? '', $system_excluded, true ) ) {
				continue;
			}
			// Skip user-type attributes — they reference internal Brevo team-member IDs.
			// Surfacing them as a text input would require recipe authors to memorize
			// numeric user IDs. Revisit if/when we add a Brevo users remote_data source.
			if ( 'user' === ( $attribute['type'] ?? '' ) ) {
				continue;
			}
			$type = $attribute['type'] ?? '';
			// Some category attributes arrive type-less but with an enumeration; treat as category.
			if ( empty( $type ) && isset( $attribute['enumeration'] ) ) {
				$attribute['type'] = 'category';
			}
			if ( empty( $attribute['type'] ) ) {
				continue;
			}
			$writable[] = $attribute;
		}

		usort(
			$writable,
			function ( $a, $b ) {
				return strcmp( $a['name'] ?? '', $b['name'] ?? '' );
			}
		);

		$this->helpers->save_app_option( $this->helpers->get_option_key( 'attributes_raw' ), $writable );

		return $writable;
	}

	/**
	 * Get templates.
	 *
	 * @param bool $force_refresh When true, bypasses the cache and re-fetches from the API.
	 *
	 * @return array
	 */
	public function get_templates( $force_refresh = false ) {
		return $this->get_cached_options( 'templates', $force_refresh );
	}

	/**
	 * Get list options.
	 *
	 * @param bool $force_refresh When true, bypasses the cache and re-fetches from the API.
	 *
	 * @return array
	 */
	public function get_lists( $force_refresh = false ) {
		return $this->get_cached_options( 'lists', $force_refresh );
	}

	/**
	 * Get cached options — read from app_option or fall back to a paged API fetch and persist.
	 *
	 * @param string $type          'templates' or 'lists' — also used as the option-key suffix.
	 * @param bool   $force_refresh When true, bypasses the cache and re-fetches from the API.
	 *
	 * @return array
	 */
	public function get_cached_options( $type, $force_refresh = false ) {

		if ( ! $force_refresh ) {
			$cached = $this->helpers->get_app_option( $this->helpers->get_option_key( $type ) );
			if ( ! empty( $cached['data'] ) && ! $cached['refresh'] ) {
				return $cached['data'];
			}
		}

		$error_id = "sync_{$type}";

		try {
			$response = 'templates' === $type
				? $this->api_request( 'get_templates' )
				: $this->api_request( 'get_lists' );

			$items = ! empty( $response['data'][ $type ] ) ? $response['data'][ $type ] : array();
			if ( empty( $items ) ) {
				throw new Exception(
					sprintf(
						// translators: %s - type of item templates or lists
						esc_html_x( 'No %s were found', 'Brevo API', 'uncanny-automator' ),
						$type
					)
				);
			}
		} catch ( Exception $e ) {
			automator_log( $e->getMessage(), "Brevo::{$error_id} Error", true, 'brevo' );
			return false;
		}

		// Generate options array.
		$options = array();
		foreach ( $items as $item ) {
			$options[] = array(
				'value' => $item['id'],
				'text'  => $item['name'],
			);
		}

		// Sort by text value.
		usort(
			$options,
			function ( $a, $b ) {
				return strcmp( $a['text'], $b['text'] );
			}
		);

		$this->helpers->save_app_option( $this->helpers->get_option_key( $type ), $options );

		return $options;
	}

	/**
	 * Check a `/v2` response for errors, in Brevo's words. On `/v3` the shared caller tells the refusal, with Brevo's
	 * own words in it.
	 *
	 * @param  mixed $response
	 * @param  array $args - Any additional args passed to the caller
	 *
	 * @return void
	 */
	protected function check_for_v2_errors( $response, $args ) {
		if ( ! empty( $response['data']['error'] ) ) {
			throw new Exception( esc_html( $response['data']['error'] ), 400 );
		}

		// Check for specific error codes.
		if ( isset( $response['data']['code'] ) && ! empty( $response['data']['code'] ) ) {
			if ( 'unauthorized' === $response['data']['code'] ) {
				// Check for IP whitelist blocking in the message
				$error_message = isset( $response['data']['message'] ) ? $response['data']['message'] : '';
				if ( self::names_unrecognised_address( (string) $error_message ) ) {
					// Brevo's own words close the message: they are what reads it as an IP block (is_address_refusal()),
					// so the settings page shows the button that lists the addresses.
					throw new Exception(
						sprintf(
							// translators: %s: Link to Brevo security page
							esc_html_x( "Brevo blocked this request because it came from an IP address your Brevo account doesn't allow. Add the platform's IP addresses to Brevo's authorised IPs (the Brevo settings page in Automator shows them), or [turn off blocking under Security → Authorized IPs](%s).", 'Brevo', 'uncanny-automator' ),
							esc_url( $this->helpers->get_const( 'BREVO_IP_SECURITY_LINK' ) )
						) . ' ' . sprintf(
							// translators: %s: Brevo's own error message
							esc_html_x( 'Brevo said: %s', 'Brevo', 'uncanny-automator' ),
							esc_html( $error_message )
						),
						400
					);
				}

				throw new Exception( esc_html( $this->helpers->get_invalid_key_message() ), 400 );
			}
		}

		// General status code check (after specific error code handling)
		if ( $response['statusCode'] >= 400 ) {
			$message = isset( $response['data']['message'] ) ? $response['data']['message'] : esc_html_x( 'Brevo API Error', 'Brevo', 'uncanny-automator' );
			throw new Exception( esc_html( $message ), 400 );
		}
	}
}
