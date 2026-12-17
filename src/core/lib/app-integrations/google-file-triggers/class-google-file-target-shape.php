<?php

namespace Uncanny_Automator\App_Integrations;

use InvalidArgumentException;
use Uncanny_Automator\App\Recipe_Builder\Trigger\Registry\Trigger_Target_Shape;

/**
 * Class Google_File_Target_Shape
 *
 * A Google file app's watched file or folder (Drive, Docs, Slides) as the platform's `FileTargetConfiguration` takes
 * it: schema 1, a `kind` of `file` or `folder`, and the resource's Drive id, in the platform's order, which its
 * intent hash is computed over.
 *
 * @package Uncanny_Automator\App_Integrations
 *
 * @since 8.3.0
 */
final class Google_File_Target_Shape implements Trigger_Target_Shape {

	/**
	 * @return string[]
	 */
	public function members(): array {
		return array( 'schema_version', 'kind', 'file_id' );
	}

	/**
	 * @param array $values Exactly members().
	 *
	 * @return array
	 * @throws InvalidArgumentException When the platform would refuse the file or folder.
	 */
	public function canonical( array $values ): array {
		if ( 1 !== $values['schema_version']
			|| ! in_array( $values['kind'], array( 'file', 'folder' ), true )
			|| ! is_string( $values['file_id'] ) || 1 !== preg_match( '/\A[A-Za-z0-9_-]{1,255}\z/', $values['file_id'] ) ) {
			throw new InvalidArgumentException( 'Invalid configured trigger configuration.' );
		}

		return array(
			'schema_version' => 1,
			'kind'           => $values['kind'],
			'file_id'        => $values['file_id'],
		);
	}
}
