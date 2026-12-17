<?php

namespace Uncanny_Automator\Integrations\ClickUp;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * A ClickUp trigger target: one ClickUp Workspace, `{schema_version: 1, team_id}`
 * (Automator-Platform `app/Integrations/ClickUp/Triggers/ClickUpTargetPolicy.php`,
 * `ClickUpTriggerTargetConfiguration`). ClickUp's API calls a Workspace a team;
 * its id is digits, sent as text.
 *
 * @package Uncanny_Automator
 *
 * @since 8.3.0
 */
final class ClickUp_Target_Shape implements Trigger_Target_Shape {

	/** A Workspace id as the platform takes it (`ClickUpTeamId`): digits, at most 20. */
	const TEAM_PATTERN = '/\A[0-9]{1,20}\z/';

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'team_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When it is not a ClickUp target.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || ! is_string( $values['team_id'] ) || 1 !== preg_match( self::TEAM_PATTERN, $values['team_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'team_id'        => $values['team_id'],
		);
	}
}
