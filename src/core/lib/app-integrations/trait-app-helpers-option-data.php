<?php

namespace Uncanny_Automator\App_Integrations;

/**
 * Trait for App option data management.
 *
 * Provides standardized option key building, cached option storage with
 * timestamp-based expiration, and common AJAX response helpers for
 * serving option data to the recipe builder.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @requires get_settings_id() string  The integration's settings ID (provided by App_Helpers).
 */
trait App_Helpers_Option_Data {

	/**
	 * Option prefix for this integration.
	 * Used to build standardized option keys and for bulk cleanup.
	 *
	 * @var string
	 */
	protected $option_prefix = '';

	/**
	 * The app's slug on the Automator App Platform, which its picker caches are filed under.
	 *
	 * @since 8.3.0
	 *
	 * @return string
	 */
	abstract public function get_platform_slug();

	/**
	 * Set the option prefix.
	 *
	 * @param string $option_prefix The option prefix.
	 *
	 * @return void
	 */
	protected function set_option_prefix( $option_prefix ) {
		$this->option_prefix = $option_prefix;
	}

	/**
	 * Get the option prefix.
	 *
	 * @return string The prefix (e.g. 'automator_mailchimp_').
	 */
	public function get_option_prefix() {
		return $this->option_prefix;
	}

	/**
	 * Get a standardized option key.
	 *
	 * Builds a full option key by combining the integration's option prefix with the given suffix.
	 * Use this method to ensure consistent option key naming across the integration.
	 *
	 * @param string $suffix The option key suffix (e.g. 'lists', 'tags', 'custom_fields').
	 *
	 * @return string The full option key (e.g. 'automator_mailchimp_lists').
	 */
	public function get_option_key( $suffix ) {
		return $this->option_prefix . $suffix;
	}

	/**
	 * Get App Option.
	 *
	 * Retrieves cached data with timestamp expiration checking.
	 *
	 * A picker's options (the default) written before the app's latest purge
	 * read as due for a refresh, whatever their age: a purge empties what it
	 * knows, and this covers a value kept before its name was filed (one saved
	 * before this release).
	 *
	 * @since 8.3.0 Picker options written before the app's latest purge are due for a refresh.
	 *
	 * @param string $option_key     The full option key (use get_option_key() to build).
	 * @param int    $refresh_check  Cache duration in seconds. Default DAY_IN_SECONDS.
	 * @param bool   $picker_options Whether the data is remote options a picker offers. False for the app's own state.
	 *
	 * @return array{data: array, timestamp: int, refresh: bool} Cached data with refresh flag.
	 */
	public function get_app_option( $option_key, $refresh_check = DAY_IN_SECONDS, $picker_options = true ) {
		$data = automator_get_option(
			$option_key,
			array(
				'data'      => array(),
				'timestamp' => 0,
			)
		);

		$timestamp = $data['timestamp'] ?? 0;
		$refresh   = ( time() - $timestamp ) > $refresh_check;

		if ( ! $refresh && $picker_options ) {
			$refresh = $this->written_before_purge( (int) $timestamp );
		}

		return array(
			'data'      => $data['data'] ?? array(),
			'timestamp' => $timestamp,
			'refresh'   => $refresh,
		);
	}

	/**
	 * Whether picker options written at `$timestamp` are older than the app's latest purge.
	 *
	 * @since 8.3.0
	 *
	 * @param int $timestamp When they were written.
	 *
	 * @return bool
	 */
	private function written_before_purge( $timestamp ) {
		$slug = (string) $this->get_platform_slug();

		if ( '' === trim( $slug ) ) {
			return false;
		}

		return \Uncanny_Automator\App\Infrastructure\automator_picker_caches()->written_before_purge( $slug, $timestamp );
	}

		/**
	 * Delete App Option.
	 *
	 * Removes a cached option entirely. Useful for cache invalidation
	 * when the underlying data has changed (e.g. after creating a new tag).
	 *
	 * @param string $suffix The option key suffix (e.g. 'tags', 'custom_fields').
	 *
	 * @return void
	 */
	public function delete_prefixed_app_option( $suffix ) {
		automator_delete_option( $this->get_option_key( $suffix ) );
	}

	/**
	 * Save App Option.
	 *
	 * Saves data with current timestamp for cache expiration tracking.
	 *
	 * A picker's remote options (the default) are filed with the app's picker
	 * caches, so every trip empties them (connections changed, an event
	 * delivered, a call refused for the account); a read that began before
	 * another request emptied them is not kept; and an empty answer is never
	 * kept, so a picker never serves "No results found" from the cache: the
	 * option is deleted and the next read asks the app again.
	 *
	 * @since 8.3.0 Files picker options with the app's picker caches.
	 *
	 * @param string $option_key     The full option key (use get_option_key() to build).
	 * @param mixed  $data           The data to cache.
	 * @param bool   $picker_options Whether the data is remote options a picker offers. False for the app's own state.
	 *
	 * @return void
	 */
	public function save_app_option( $option_key, $data, $picker_options = true ) {
		if ( $picker_options && empty( $data ) ) {
			automator_delete_option( $option_key );
			return;
		}

		if ( $picker_options ) {
			$this->track_picker_option( $option_key );
		}

		automator_update_option(
			$option_key,
			array(
				'data'      => $data,
				'timestamp' => time(),
			),
			false
		);
	}

	/**
	 * Watch an option of picker options, so its write is filed with the app's
	 * picker caches (and not kept when another request emptied them since this
	 * one started).
	 *
	 * @since 8.3.0
	 *
	 * @param string $option_key The full option key.
	 *
	 * @return void
	 */
	private function track_picker_option( $option_key ) {
		$slug = (string) $this->get_platform_slug();

		if ( '' === trim( $slug ) || '' === trim( (string) $option_key ) ) {
			return;
		}

		\Uncanny_Automator\App\Infrastructure\automator_picker_caches()->track_option( $slug, (string) $option_key );
	}

	////////////////////////////////////////////////////////////
	// AJAX helpers
	////////////////////////////////////////////////////////////

	/**
	 * Check if the request is an AJAX refresh.
	 * - Used for handling AJAX requests from Recipe Builder when requesting data for options.
	 * - This is a common pattern when saving the option data to uap_options
	 * - When this refresh context is detected the user is attempting to retrieve updated data for the integration.
	 *
	 * @return bool
	 */
	public function is_ajax_refresh() {
		$context = automator_filter_has_var( 'context', INPUT_POST )
			? automator_filter_input( 'context', INPUT_POST )
			: '';
		return 'refresh-button' === $context;
	}

	/**
	 * Get the AJAX POST values.
	 *
	 * @return array
	 */
	public function get_values_from_ajax() {
		return automator_filter_has_var( 'values', INPUT_POST )
			? automator_filter_input_array( 'values', INPUT_POST )
			: array();
	}

	/**
	 * Get a field value from the AJAX POST values.
	 *
	 * @param string $key The field key.
	 *
	 * @return string
	 */
	public function get_values_field_from_ajax( $key ) {
		$values = $this->get_values_from_ajax();

		return isset( $values[ $key ] )
			? sanitize_text_field( wp_unslash( $values[ $key ] ) )
			: '';
	}

	/**
	 * Send a JSON error response.
	 *
	 * @param string $error The error message.
	 * @param string $key   The key for the empty data array. Default 'options'.
	 *
	 * @return void
	 */
	public function ajax_error( $error, $key = 'options' ) {
		wp_send_json(
			array(
				'success' => false,
				'error'   => $error,
				$key      => array(),
			)
		);
	}

	/**
	 * Send a JSON success response.
	 *
	 * @param array  $data The data to send.
	 * @param string $key  The key for the data array. Default 'options'.
	 *
	 * @return void
	 */
	public function ajax_success( $data, $key = 'options' ) {
		wp_send_json(
			array(
				'success' => true,
				$key      => $data,
			)
		);
	}
}
