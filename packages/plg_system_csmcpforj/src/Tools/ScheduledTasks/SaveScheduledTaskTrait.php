<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\ScheduledTasks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;

/** Shared by create_scheduled_task and update_scheduled_task. */
trait SaveScheduledTaskTrait
{
	private function stFieldsSchema(): array
	{
		return [
			'title'    => ['type' => 'string'],
			'schedule' => $this->stScheduleSchema(),
			'params'   => ['type' => 'object', 'description' => 'The task type\'s own options, e.g. {"logDeletePeriod": 30} for delete.actionlogs. get_scheduled_task on a task of the same type shows the keys.'],
			'state'    => ['type' => 'string', 'enum' => ['enabled', 'disabled', 'trashed'], 'description' => 'Needs Edit State.'],
			'priority' => ['type' => 'integer', 'enum' => [-1, 0, 1], 'description' => '-1 low, 0 normal, 1 high.'],
			'note'     => ['type' => 'string'],
			'individual_log' => ['type' => 'boolean', 'description' => 'Write this task to its own log file.'],
			'log_file' => ['type' => 'string'],
		];
	}

	private function stSave(array $data): ToolResult
	{
		$model = $this->getModel('com_scheduler', 'Task');
		$isNew = (int) $data['id'] === 0;

		if (!$model->save($data)) {
			return ToolResult::error('Nothing was saved. com_scheduler refused: ' . strip_tags((string) $model->getError()));
		}

		$id  = $isNew ? (int) $model->getState('task.id') : (int) $data['id'];
		$row = $id > 0 ? $this->stRow($id) : null;

		return ToolResult::json(['ok' => true, 'id' => $id, 'task' => $row === null ? null : $this->stOut($row)]);
	}
}
