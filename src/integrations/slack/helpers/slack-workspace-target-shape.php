<?php
/**
 * Slack Workspace Target Shape
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\Slack;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * The watched workspace as the platform's `PlatformSlackTargetConfiguration`
 * takes it (kind `workspace`): schema 1, the kind, the connection's own
 * workspace (`T…`, or `E…` on Enterprise Grid), and whether the site receives
 * who made a new channel, in that order (a new member always carries their
 * own). The new-member trigger watches it; the platform refuses any other
 * workspace.
 *
 * @since 8.3.0
 */
final class Slack_Workspace_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'kind', 'slack_id', 'author_details' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the workspace.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version'] || 'workspace' !== $values['kind'] || ! is_string( $values['slack_id'] ) || 1 !== preg_match( '/\A[TE][A-Z0-9]{2,31}\z/', $values['slack_id'] ) || ! is_bool( $values['author_details'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'kind'           => 'workspace',
			'slack_id'       => $values['slack_id'],
			'author_details' => $values['author_details'],
		);
	}
}
