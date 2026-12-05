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
use Joomla\Component\Scheduler\Administrator\Scheduler\Scheduler;
use Joomla\Component\Scheduler\Administrator\Task\Status;

/**
 * The admin's Run Test button: runs one task now, through Joomla's Scheduler,
 * even when it is disabled, and records the run like a scheduled one.
 */
final class RunScheduledTaskTool extends AbstractTool
{
	use ScheduledTasksTrait;

	public function getName(): string { return 'run_scheduled_task'; }

	public function getDescription(): string
	{
		return 'Run a scheduled task now (the admin\'s Run Test), even if it is disabled, and return the result: exit '
			. 'code, status and duration. It does what the task does (delete old logs, send update emails, …). Not when '
			. 'it is already running. Needs Test Run on the task.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id = $this->requirePositiveInt($arguments, 'id');

		if ($this->stRow($id) === null) {
			return ToolResult::error('No scheduled task with id ' . $id . '.');
		}

		$this->requireCoreAction($actor, 'core.testrun', 'com_scheduler.task.' . $id, 'run scheduled task ' . $id);

		$task = (new Scheduler())->runTask(['id' => $id, 'allowDisabled' => true, 'allowConcurrent' => false]);

		if ($task === null) {
			return ToolResult::error('The task did not run: it is locked (already running, or stuck: unlock_scheduled_tasks) '
				. 'or its Task plugin is disabled.');
		}

		$content = [];

		foreach ($task->getContent() as $key => $value) {
			if (is_scalar($value) || $value === null) {
				$content[$key] = $value;
			} elseif ($value instanceof \Throwable) {
				$content[$key] = $this->exceptionTextForClient($value, $actor);
			}
		}

		$status = (int) ($content['status'] ?? -1);

		return ToolResult::json([
			'ok'        => $status === Status::OK,
			'id'        => $id,
			'exit_code' => $status,
			'meaning'   => match ($status) {
				Status::OK           => 'finished OK',
				Status::WILL_RESUME  => 'paused, will resume on its next run',
				Status::NO_ROUTINE   => 'no plugin handles this task type',
				Status::NO_RUN       => 'did not run',
				default              => 'failed (see the task\'s log)',
			},
			'result'    => $content,
			'task'      => $this->stOut((array) $this->stRow($id)),
		]);
	}
}
