<?php

namespace Uncanny_Automator\App_Integrations;

use Exception;
use RuntimeException;
use Uncanny_Automator\App\Infrastructure\Database\Locked_Option_Change;

/**
 * Trait App_Webhook_Manager
 *
 * Opt-in trait for App_Webhooks concrete classes whose external API supports
 * adding, editing, and deleting per-resource webhook subscriptions (e.g.,
 * per-project webhooks for Asana, per-repository webhooks for GitHub).
 *
 * Composed alongside `extends App_Webhooks`, never as a standalone:
 *
 *   class Asana_Webhooks extends App_Webhooks {
 *       use App_Webhook_Manager;
 *       public function fetch_resources() { ... }
 *       public function format_resource_for_storage( $resource ) { ... }
 *       public function create_webhook( $id, $events ) { ... }
 *       public function update_webhook( $id, $events ) { ... }
 *       public function delete_webhook( $id ) { ... }
 *   }
 *
 * Storage: a single option keyed by `automator_{settings_id}_webhook_manager`,
 * containing an associative array of resource entries. Each entry conforms to:
 *   [
 *       'id'      => string,
 *       'name'    => string,
 *       'hook_id' => string|null,
 *       'events'  => string[],
 *       'meta'    => array,
 *   ]
 *
 * Concrete implementations of `format_resource_for_storage()` MUST cast `id`,
 * `name`, and `hook_id` to `string` (e.g., `(string) $api_resource['id']`) to
 * keep the canonical-shape promise across APIs that return integer IDs.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @property \Uncanny_Automator\App_Integrations\App_Helpers $helpers
 * @method bool store_webhooks_enabled_status( bool $enabled )
 */
trait App_Webhook_Manager {

	/**
	 * Fetch the integration's webhook-eligible resources from its remote API.
	 *
	 * @param bool $force_refresh When true, concretes must bypass any
	 *                            helper-side cache and re-hit the remote API.
	 *                            Used by `refresh_webhook_manager_config()` so
	 *                            the manual / settings-page-TTL refresh path
	 *                            actually surfaces newly-created upstream resources.
	 *
	 * @return array Array of raw resources to be normalized into the canonical shape.
	 */
	abstract public function fetch_resources( $force_refresh = false );

	/**
	 * Normalize a raw resource into the canonical stored shape.
	 *
	 * @param array $resource A single raw resource as returned by `fetch_resources()`.
	 *
	 * @return array Canonical-shape entry with id, name, hook_id, events, and meta keys.
	 */
	abstract public function format_resource_for_storage( $resource );

	/**
	 * Required: delete one webhook subscription on the external API.
	 *
	 * @param string $resource_id The canonical resource ID (matches `id` in the canonical entry).
	 *
	 * @return void
	 */
	abstract public function delete_webhook( $resource_id );

	/**
	 * Get the option name where this integration's manager config is stored.
	 *
	 * @return string
	 */
	public function get_webhook_manager_option_name() {
		return 'automator_' . $this->helpers->get_settings_id() . '_webhook_manager';
	}

	/**
	 * Read the raw stored manager option. Single seam concrete classes can
	 * override to detect-and-canonicalize legacy stored shapes in flight,
	 * keeping shape-migration concerns inside the integration that owns them.
	 *
	 * The read is strict: a database that does not answer is not an empty manager, so it throws and nothing is
	 * written from it.
	 *
	 * @return mixed Whatever is stored under the manager option, or `array()` when unset.
	 *
	 * @throws RuntimeException When the database does not answer.
	 */
	protected function read_webhook_manager_option() {
		$stored    = automator_options()->get_option_strictly( $this->get_webhook_manager_option_name(), array() );
		$canonical = $this->canonicalize_webhook_manager_config( $stored );

		// A legacy shape is saved in its canonical form under the lock, from the record read there.
		return $canonical === $stored ? $stored : $this->change_webhook_manager_config( static fn ( $current ) => $current );
	}

	/**
	 * Convert a stored legacy shape into the canonical one. Pure: it reads nothing and writes nothing, so it runs
	 * on the record a locked change has just read, and no change depends on an earlier read having migrated it.
	 * Concrete classes with a legacy shape override it; the default keeps the record as it is.
	 *
	 * @param mixed $stored What is stored under the manager option.
	 *
	 * @return mixed The canonical record.
	 */
	protected function canonicalize_webhook_manager_config( $stored ) {
		return $stored;
	}

	/**
	 * Change the stored manager config under the option's lock, from what the database holds now.
	 *
	 * Nothing here may call the remote API: the callback decides from the stored value alone.
	 *
	 * @param callable $change Takes the stored config and returns the new one.
	 *
	 * @return array The config now stored.
	 *
	 * @throws RuntimeException When the database does not answer, the lock stays held, or the write was not kept.
	 */
	protected function change_webhook_manager_config( callable $change ) {
		$stored = ( new Locked_Option_Change() )->change(
			$this->get_webhook_manager_option_name(),
			function ( $current ) use ( $change ) {
				$current = $this->canonicalize_webhook_manager_config( $current );

				return $change( is_array( $current ) ? $current : array() );
			},
			array()
		);

		return is_array( $stored ) ? $stored : array();
	}

	/**
	 * Get the manager config; lazily fetch and persist when no stored copy exists.
	 *
	 * @return array Associative array keyed by canonical resource ID.
	 */
	public function get_webhook_manager_config() {
		try {
			$stored = $this->read_webhook_manager_option();
		} catch ( RuntimeException $unread ) {
			// An unanswered read is not an empty manager: nothing is fetched or written from it.
			$this->log_webhook_manager_failure( $unread );
			return array();
		}

		if ( ! empty( $stored ) ) {
			return $stored;
		}

		$resources = $this->fetch_resources();
		if ( empty( $resources ) ) {
			return array();
		}

		$config = array();
		foreach ( $resources as $resource ) {
			$entry                  = $this->format_resource_for_storage( $resource );
			$config[ $entry['id'] ] = $entry;
		}

		// The fetch above took time: a subscription saved meanwhile stays, so a stored config is never replaced.
		try {
			return $this->change_webhook_manager_config(
				static function ( $current ) use ( $config ) {
					return empty( $current ) ? $config : $current;
				}
			);
		} catch ( RuntimeException $unsaved ) {
			$this->log_webhook_manager_failure( $unsaved );
			return array();
		}
	}

	/**
	 * Persist the manager config under the manager option name.
	 *
	 * @param array $config Canonical-shape config keyed by resource ID.
	 *
	 * @return void
	 */
	public function store_webhook_manager_config( $config ) {
		automator_update_option( $this->get_webhook_manager_option_name(), $config );
	}

	/**
	 * Log a manager config read or write that failed.
	 *
	 * @param RuntimeException $failure The failure.
	 *
	 * @return void
	 */
	private function log_webhook_manager_failure( RuntimeException $failure ) {
		automator_log(
			'Webhook manager config not read or saved: ' . $failure->getMessage(),
			'App_Webhook_Manager',
			AUTOMATOR_DEBUG_MODE,
			$this->helpers->get_settings_id()
		);
	}

	/**
	 * Update a single resource entry in the manager config and refresh the
	 * webhooks-enabled gate based on whether any entry is now subscribed.
	 *
	 * @param string $resource_id Canonical resource ID.
	 * @param array  $entry       Canonical-shape entry for the resource.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the stored config cannot be read or saved. The remote call that came before
	 *                          is not undone; the caller reports the failure.
	 */
	public function update_resource_in_manager_config( $resource_id, $entry ) {
		// Only this resource's entry is set, on the config the database holds now: another resource's
		// subscription saved while the remote call ran is kept.
		$set = static function ( $current ) use ( $resource_id, $entry ) {
			$current[ $resource_id ] = $entry;
			return $current;
		};
		try {
			$config = $this->change_webhook_manager_config( $set );
		} catch ( RuntimeException $busy ) {
			// The remote call is made and cannot be undone here: the entry is saved with one more try.
			$config = $this->change_webhook_manager_config( $set );
		}
		$this->refresh_webhooks_enabled_status( $config );
	}

	/**
	 * Recompute and persist the webhooks-enabled flag from the manager config.
	 *
	 * Enabled when at least one entry has a non-empty `hook_id` (i.e., is
	 * actively subscribed at the remote service).
	 *
	 * @param array $config Canonical-shape manager config.
	 *
	 * @return void
	 */
	protected function refresh_webhooks_enabled_status( $config ) {
		$enabled = false;
		foreach ( $config as $entry ) {
			if ( ! empty( $entry['hook_id'] ) ) {
				$enabled = true;
				break;
			}
		}
		$this->store_webhooks_enabled_status( $enabled );
	}

	/**
	 * Re-fetch resources from the remote API and reconcile the stored manager
	 * config against the live list. Subscription state on existing entries is
	 * preserved (`hook_id`, `events`, `meta.secret`, `meta.connected_at`); newly
	 * discovered resources are seeded; resources that no longer exist remotely
	 * are dropped UNLESS they still carry an active `hook_id` (kept visible so
	 * the user can clean up the orphaned subscription).
	 *
	 * Stamps `mark_webhook_manager_refreshed()` on success so the settings page
	 * staleness gate can see fresh data.
	 *
	 * Intended to be called only from the settings-page render path or the
	 * matching "Refresh" REST handler — never during trigger/action processing.
	 *
	 * @return array The merged manager config keyed by resource ID.
	 */
	public function refresh_webhook_manager_config() {
		// The remote fetch holds no lock; the merge runs on the config the database holds after it.
		$resources = $this->fetch_resources( true );

		$merged = $this->change_webhook_manager_config(
			function ( $stored ) use ( $resources ) {
				$merged = array();

				foreach ( $resources as $resource ) {
					$formatted = $this->format_resource_for_storage( $resource );
					$id        = $formatted['id'];

					if ( isset( $stored[ $id ] ) ) {
						$formatted['hook_id']              = $stored[ $id ]['hook_id'] ?? null;
						$formatted['events']               = $stored[ $id ]['events'] ?? array();
						$formatted['meta']['secret']       = $stored[ $id ]['meta']['secret'] ?? null;
						$formatted['meta']['connected_at'] = $stored[ $id ]['meta']['connected_at'] ?? null;
					}

					$merged[ $id ] = $formatted;
				}

				// Preserve orphans that still carry an active hook so the user can disconnect them.
				foreach ( $stored as $id => $entry ) {
					if ( ! isset( $merged[ $id ] ) && ! empty( $entry['hook_id'] ) ) {
						$merged[ $id ] = $entry;
					}
				}

				return $merged;
			}
		);

		$this->mark_webhook_manager_refreshed();

		return $merged;
	}

	/**
	 * Get the option key used to track when the manager config was last refreshed.
	 *
	 * Marker storage uses the standard `App_Helpers_Option_Data` envelope
	 * (`{ data: [], timestamp: int }`) — the `data` slot is intentionally unused;
	 * we only need the timestamp + the trait's stale-vs-fresh flag.
	 *
	 * @return string
	 */
	public function get_webhook_manager_refreshed_marker_key() {
		return $this->helpers->get_option_key( 'webhook_manager_refreshed' );
	}

	/**
	 * Read the staleness marker for the manager config.
	 *
	 * @param int $ttl Maximum age (in seconds) before the marker reports stale.
	 *
	 * @return array{data: array, timestamp: int, refresh: bool}
	 */
	public function get_webhook_manager_marker( $ttl = DAY_IN_SECONDS ) {
		// The app's own state, not a picker's options: no purge makes it due.
		return $this->helpers->get_app_option( $this->get_webhook_manager_refreshed_marker_key(), $ttl, false );
	}

	/**
	 * Stamp the staleness marker with `time()`. Called from
	 * `refresh_webhook_manager_config()` after a successful re-fetch.
	 *
	 * @return void
	 */
	public function mark_webhook_manager_refreshed() {
		// The app's own state, not a picker's options: no trip empties it.
		$this->helpers->save_app_option( $this->get_webhook_manager_refreshed_marker_key(), array(), false );
	}

	/**
	 * Best-effort delete every subscribed webhook tracked in the manager config.
	 *
	 * Intended for disconnect / uninstall flows. Failures are logged and the
	 * loop continues so a single bad resource doesn't block the rest.
	 *
	 * @return void
	 */
	public function delete_all_managed_webhooks() {
		$config = $this->get_webhook_manager_config();
		if ( empty( $config ) ) {
			return;
		}

		foreach ( $config as $entry ) {
			if ( empty( $entry['hook_id'] ) ) {
				continue;
			}
			try {
				$this->delete_webhook( $entry['id'] );
			} catch ( Exception $e ) {
				automator_log(
					'Failed to delete managed webhook for ' . $entry['name'] . ': ' . $e->getMessage(),
					'App_Webhook_Manager bulk delete',
					AUTOMATOR_DEBUG_MODE,
					$this->helpers->get_settings_id()
				);
			}
		}
	}
}
