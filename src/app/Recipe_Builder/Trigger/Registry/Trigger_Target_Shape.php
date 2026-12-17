<?php
/** One app's configured trigger target, as the platform's target policy for that app takes it. @package Uncanny_Automator */
declare( strict_types=1 );

namespace Uncanny_Automator\App\Recipe_Builder\Trigger\Registry;

/**
 * A configured target's `configuration`, as one app's platform policy takes it
 * (Google Sheets' schema 2, a Google file app's file or folder…). The app
 * registers it in Trigger_Target_Shape_Registry, which matches a
 * configuration to it by its exact members; core knows no app's members.
 *
 * The canonical form is what the trigger journal stores and what the
 * platform's intent hash is computed over, so it keeps the platform's member
 * order byte for byte: a record the journal stored must read back as the same
 * bytes, or the journal refuses it as noncanonical.
 *
 * An implementation has a constructor with no arguments and no state: the
 * registry builds it from its class name, once per request.
 *
 * @since 8.3.0
 */
interface Trigger_Target_Shape {

	/**
	 * The configuration's members, in the platform's order.
	 *
	 * @return string[]
	 */
	public function members(): array;

	/**
	 * The configuration as the platform takes it: its members in members()'s
	 * order, each as the platform bounds it.
	 *
	 * @param array $values Exactly members(), in any order.
	 *
	 * @return array
	 * @throws \InvalidArgumentException When a member holds what the platform refuses.
	 */
	public function canonical( array $values ): array;
}
