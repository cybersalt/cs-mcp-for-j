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

final class GetScheduledTaskTool extends AbstractTool
{
	use ScheduledTasksTrait;

	public function getName(): string { return 'get_scheduled_task'; }

	public function getDescription(): string
	{
		return 'One scheduled task: type, title, status, schedule (execution_rules and the cron_rules Joomla built), '
			. 'its own options (params), next and last run, last exit code, times run and failed, priority, note, and '
			. 'whether it is locked (running, or stuck after a crash: unlock_scheduled_tasks).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_scheduler', 'see scheduled tasks');

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->stRow($id);

		if ($row === null) {
			return ToolResult::error('No scheduled task with id ' . $id . '.');
		}

		$out = $this->stOut($row);
		$out['type_title'] = $this->stTypes()[(string) $row['type']]['title'] ?? null;

		return ToolResult::json($out);
	}
}
