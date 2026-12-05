<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\PrivateMessages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class SetPrivateMessageStateTool extends AbstractTool
{
	use PrivateMessagesTrait;

	public function getName(): string { return 'set_private_message_state'; }

	public function getDescription(): string
	{
		return 'Mark private messages in the connected account\'s inbox as read or unread, or trash them. Pass ids. '
			. 'delete_private_messages deletes trashed ones for good.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['ids', 'status'],
			'properties' => [
				'ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 500],
				'status' => ['type' => 'string', 'enum' => ['read', 'unread', 'trashed']],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->pmRequireAccess($actor);

		[$own, $notYours] = $this->pmOwnIds($actor, (array) $arguments['ids']);

		if ($own === []) {
			return ToolResult::error('Nothing was changed. None of those messages is in your inbox.');
		}

		$model = $this->getModel('com_messages', 'Message');
		$pks   = $own;

		if (!$model->publish($pks, self::$pmStates[(string) $arguments['status']])) {
			return ToolResult::error('Nothing was changed. com_messages refused: ' . strip_tags((string) $model->getError()));
		}

		return ToolResult::json(['ok' => true, 'changed' => $own, 'status' => $arguments['status']] + ($notYours === [] ? [] : ['not_in_your_inbox' => $notYours]));
	}
}
