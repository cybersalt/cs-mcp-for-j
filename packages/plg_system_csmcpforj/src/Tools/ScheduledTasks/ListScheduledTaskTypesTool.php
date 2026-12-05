<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\ScheduledTasks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ListScheduledTaskTypesTool extends AbstractTool
{
	use ScheduledTasksTrait;

	public function getName(): string { return 'list_scheduled_task_types'; }

	public function getDescription(): string
	{
		return 'The kinds of scheduled task this site can run (System → Scheduled Tasks → New): their type id, title and '
			. 'description, from the enabled Task plugins (e.g. "delete.actionlogs", "session.gc", "update.notification"). '
			. 'Use the id as "type" in create_scheduled_task.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_scheduler', 'see scheduled tasks');

		$types = array_values($this->stTypes());

		return ToolResult::json(['count' => count($types), 'types' => $types]);
	}
}
