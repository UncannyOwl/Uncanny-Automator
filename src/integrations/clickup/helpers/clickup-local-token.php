<?php
/**
 * ClickUp Local Token
 *
 * @package Uncanny_Automator
 * @author  Uncanny Owl
 */

namespace Uncanny_Automator\Integrations\ClickUp;

use Uncanny_Automator\App_Integrations\App_V3_Route_Local_Token;
use RuntimeException;

/**
 * The `/v2` ClickUp sign-in (the option `automator_clickup_client`: the token and
 * the ClickUp user it belongs to), as the shared gate that deletes it once ClickUp
 * is proven on `/v3` sees it
 * ({@see \Uncanny_Automator\App_Integrations\App_Local_Token_Retirement}).
 *
 * The one resource is the account, always: the ClickUp user each path is signed
 * in as (`get_authorized_user` and `get-user`: free, and the same `GET /user`
 * on the platform). A take-over of another ClickUp user's token answers another
 * user, so the sign-in is kept. Nothing is written. On core's
 * App_V3_Route_Local_Token.
 *
 * @property ClickUp_App_Helpers $helpers
 *
 * @since 8.3.0
 */
final class ClickUp_Local_Token extends App_V3_Route_Local_Token {

	/** The actions. */
	const ACTION_CODES = array(
		'CLICKUP_SPACE_LIST_TASK_CREATE',
		'CLICKUP_SPACE_LIST_TASK_TAG_UPDATE',
		'CLICKUP_SPACE_LIST_TASK_DELETE',
		'CLICKUP_SPACE_LIST_TASK_COMMENT_CREATE',
		'CLICKUP_SPACE_LIST_TASK_TAG_ADD',
		'CLICKUP_SPACE_LIST_TASK_TAG_REMOVE',
		'CLICKUP_LIST_CREATE',
		'CLICKUP_TASK_FIND',
		'CLICKUP_TASK_GET',
		'CLICKUP_TASK_RENAME',
		'CLICKUP_TASK_STATUS_SET',
		'CLICKUP_TASK_CUSTOM_FIELD_SET',
		'CLICKUP_TASK_ASSIGNEES_UPDATE',
		'CLICKUP_TASK_MOVE',
		'CLICKUP_TASK_LIST_ADD',
		'CLICKUP_TASK_LIST_REMOVE',
		'CLICKUP_TASK_DEPENDENCY_ADD',
		'CLICKUP_TASK_DEPENDENCY_REMOVE',
		'CLICKUP_TASK_LINK_ADD',
		'CLICKUP_TASK_MERGE',
		'CLICKUP_TASK_TEMPLATE_CREATE',
		'CLICKUP_TASK_CHECKLIST_ADD',
		'CLICKUP_CHECKLIST_ITEM_ADD',
		'CLICKUP_TASK_ATTACHMENT_ADD',
		'CLICKUP_COMMENT_REPLY_ADD',
		'CLICKUP_COMMENT_UPDATE',
		'CLICKUP_COMMENT_DELETE',
		'CLICKUP_TIME_ENTRY_CREATE',
		'CLICKUP_FOLDER_CREATE',
	);

	/** The one resource: the ClickUp user the sign-in is for. */
	private const ACCOUNT = 'account';

	/**
	 * @return string[]
	 */
	protected function action_codes(): array {

		return self::ACTION_CODES;
	}

	/**
	 * The account, always, live recipe or not: it is the proof that both paths are one ClickUp user.
	 *
	 * @return array<string, string> The resource, named as the settings page names it.
	 */
	public function live_resources(): array {

		return array( self::ACCOUNT => esc_html_x( 'ClickUp account', 'ClickUp', 'uncanny-automator' ) );
	}

	/**
	 * One network read of the ClickUp user on the route.
	 *
	 * @param string $resource_id The account.
	 * @param bool   $v3          Whether the read goes to `/v3/clickup`.
	 *
	 * @return array{user_id: string, username: string, email: string}
	 * @throws RuntimeException When there is no caller to read with, or the resource is not the account.
	 * @throws \Exception       When the path cannot read the account.
	 */
	public function read_resource( string $resource_id, bool $v3 ): array {

		$caller = $this->caller();

		if ( self::ACCOUNT !== $resource_id ) {
			throw new RuntimeException( 'ClickUp reads only its account.' );
		}

		return $caller->on_route(
			$v3,
			static function ( ClickUp_Api_Caller $api ): array {
				return $api->read_user();
			}
		);
	}
}
