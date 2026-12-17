<?php
namespace Uncanny_Automator\App_Integrations;

/**
 * What an app that moved from `/v2` to `/v3` tells {@see App_Local_Token_Retirement},
 * the gate that deletes its local `/v2` token once `/v3` is proven.
 *
 * The app knows its token, its live recipes and how to read one of the
 * things they use; the gate decides when the token goes, times the reads and
 * compares the two paths' answers, the same way for every app.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
interface App_Local_Token {

	/**
	 * The app's name, as the settings page says it.
	 *
	 * @return string
	 */
	public function app_name(): string;

	/**
	 * Where the app's calls go: whether the site holds the token, the
	 * off-switch, and the connection its `/v3` calls carry.
	 *
	 * @return App_Platform_Route
	 */
	public function route(): App_Platform_Route;

	/**
	 * Delete the local `/v2` token, and nothing else: no disconnect, no other
	 * option, no connection.
	 *
	 * @return void
	 */
	public function delete_local_token(): void;

	/**
	 * Every resource a live recipe uses, the ones the read check reads.
	 *
	 * @return array<string, string> The name to show, by resource id.
	 */
	public function live_resources(): array;

	/**
	 * Read one resource on one path. Nothing is written. The answer is what
	 * both paths must agree on, as named parts (for example `worksheets`).
	 *
	 * @param string $resource_id A key of live_resources().
	 * @param bool   $v3       Whether the read goes to `/v3`; `/v2` with the local token otherwise.
	 *
	 * @return array<string, mixed>
	 * @throws \Throwable When the path cannot read it.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array;

	/**
	 * The codes of the app's actions that live recipes use.
	 *
	 * @return string[]
	 */
	public function live_action_codes(): array;
}
