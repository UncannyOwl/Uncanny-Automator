<?php

namespace Uncanny_Automator\Integrations\Ninja_Tables;

/**
 * Trait Ninja_Tables_Requirements
 *
 * What the Ninja Tables actions state they need (R35): Ninja Tables 5.2.17 or newer, the first
 * release with the table engine and row reader the actions write through. Below it the builder
 * shows them Locked with an update row.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
trait Ninja_Tables_Requirements {

	/**
	 * Ninja Tables, from 5.2.17.
	 *
	 * Only the literal, so the feed exporter can read it as text.
	 *
	 * @since 8.3.0
	 *
	 * @return array The plugin details.
	 */
	public static function ninja_tables_plugin_details(): array {
		return array(
			'plugin_file'       => 'ninja-tables/ninja-tables.php',
			'plugin_name'       => 'Ninja Tables',
			'distribution_type' => 'wp_org',
			'min_version'       => '5.2.17',
		);
	}

	/**
	 * Whether the Ninja Tables that is loaded has the table engine, from its own folder or a renamed one.
	 *
	 * @since 8.3.0
	 *
	 * @return bool|null
	 */
	protected function is_plugin_compatible(): ?bool {
		return $this->item_helpers->engine_ready();
	}
}
