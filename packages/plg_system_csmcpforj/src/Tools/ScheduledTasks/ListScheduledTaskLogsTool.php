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
use Joomla\Database\ParameterType;

/** Scheduled Tasks → Logs (#__scheduler_logs, Joomla 5.0+): one row per run. */
final class ListScheduledTaskLogsTool extends AbstractTool
{
	use ScheduledTasksTrait;

	public function getName(): string { return 'list_scheduled_task_logs'; }

	public function getDescription(): string
	{
		return 'The run history of scheduled tasks (Scheduled Tasks → Logs): task, type, exit code, duration, when it '
			. 'ran and the next run. Filter by task id or only failed runs; newest first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'task_id'     => ['type' => 'integer'],
				'only_failed' => ['type' => 'boolean', 'description' => 'Exit code other than 0 (OK) and 123 (will resume).'],
				'limit'       => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
				'offset'      => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_scheduler', 'see scheduled task logs');

		$db = $this->db;

		if (!in_array($db->getPrefix() . 'scheduler_logs', $db->getTableList(), true)) {
			return ToolResult::error('This Joomla version keeps no scheduled task logs (they came in Joomla 5.0).');
		}

		$query = $db->getQuery(true)->from($db->quoteName('#__scheduler_logs'));

		if (isset($arguments['task_id'])) {
			$taskId = (int) $arguments['task_id'];
			$query->where($db->quoteName('taskid') . ' = :tid')->bind(':tid', $taskId, ParameterType::INTEGER);
		}

		if (!empty($arguments['only_failed'])) {
			$query->whereNotIn($db->quoteName('exitcode'), [0, 123], ParameterType::INTEGER);
		}

		$total  = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();
		$limit  = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
		$offset = max(0, (int) ($arguments['offset'] ?? 0));

		$rows = $db->setQuery(
			$query->select($db->quoteName(['id', 'taskid', 'taskname', 'tasktype', 'exitcode', 'duration', 'lastdate', 'nextdate']))
				->order($db->quoteName('id') . ' DESC'),
			$offset,
			$limit
		)->loadAssocList();

		return ToolResult::json(['total' => $total, 'count' => count($rows), 'logs' => $rows]);
	}
}
