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

/** The Scheduled Tasks list's Unlock button (TaskModel::unlock()). */
final class UnlockScheduledTasksTool extends AbstractTool
{
	use ScheduledTasksTrait;

	public function getName(): string { return 'unlock_scheduled_tasks'; }

	public function getDescription(): string
	{
		return 'Release the lock on scheduled tasks that stay "running" after a crash or timeout, so they can run again '
			. '(the list\'s Unlock button). Pass ids. Only for tasks that are really stuck.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['ids'],
			'properties'           => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$ids    = array_values(array_filter(array_map('intval', (array) $arguments['ids']), fn (int $id): bool => $id > 0 && $this->stRow($id) !== null));
		$locked = [];

		foreach ($ids as $id) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_scheduler.task.' . $id, 'unlock scheduled task ' . $id);

			if ($this->stRow($id)['locked'] !== null) {
				$locked[] = $id;
			}
		}

		if ($locked === []) {
			return ToolResult::json(['ok' => true, 'unlocked' => [], 'note' => 'None of them was locked.']);
		}

		$model = $this->getModel('com_scheduler', 'Task');
		$pks   = $locked;

		return $model->unlock($pks)
			? ToolResult::json(['ok' => true, 'unlocked' => $locked])
			: ToolResult::error('com_scheduler refused: ' . strip_tags((string) $model->getError()));
	}
}
