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

final class CreateScheduledTaskTool extends AbstractTool
{
	use ScheduledTasksTrait;
	use SaveScheduledTaskTrait;

	public function getName(): string { return 'create_scheduled_task'; }

	public function getDescription(): string
	{
		return 'Add a scheduled task (System → Scheduled Tasks → New). Required: type (list_scheduled_task_types), title '
			. 'and schedule, e.g. {"rule": "interval-days", "interval": 1, "exec_time": "03:00"}. Joomla works out the next '
			. 'run time. Tasks run when the site gets visits (lazy scheduler) or from a cron / web-cron, as set in '
			. 'Scheduled Tasks Options. Needs Create; a status other than enabled needs Edit State.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['type', 'title', 'schedule'],
			'properties'           => ['type' => ['type' => 'string']] + $this->stFieldsSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.create', 'com_scheduler', 'add scheduled tasks');

		$type = $this->requireString($arguments, 'type');

		if (!isset($this->stTypes()[$type])) {
			return ToolResult::error('Nothing was saved. "' . $type . '" is not a task type on this site (list_scheduled_task_types; '
				. 'its Task plugin may be disabled).');
		}

		$state = (string) ($arguments['state'] ?? 'enabled');

		if ($state !== 'enabled') {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_scheduler', 'set a task\'s status');
		}

		$params = (array) ($arguments['params'] ?? []);

		foreach (['individual_log', 'log_file'] as $key) {
			if (array_key_exists($key, $arguments)) {
				$params[$key] = is_bool($arguments[$key]) ? (int) $arguments[$key] : (string) $arguments[$key];
			}
		}

		return $this->stSave([
			'id'              => 0,
			'type'            => $type,
			'title'           => $this->requireString($arguments, 'title'),
			'state'           => self::$stStates[$state],
			'priority'        => (int) ($arguments['priority'] ?? 0),
			'note'            => (string) ($arguments['note'] ?? ''),
			'execution_rules' => $this->stRules((array) $arguments['schedule']),
			'params'          => $params,
			'created_by'      => (int) $actor->id,
		]);
	}
}
