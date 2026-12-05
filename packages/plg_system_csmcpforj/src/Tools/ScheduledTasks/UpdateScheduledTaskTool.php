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

/**
 * TaskModel::save() always needs execution_rules and rebuilds next_execution
 * from them, so the stored schedule is passed back when it isn't changing.
 * The type can't change (the model keeps the stored one), as in the admin.
 *
 * @partial-save-safe TaskModel::save() reads execution_rules unconditionally; it is backfilled from the stored row unless a new schedule is passed. Verified 2026-12-04.
 */
final class UpdateScheduledTaskTool extends AbstractTool
{
	use ScheduledTasksTrait;
	use SaveScheduledTaskTrait;

	public function getName(): string { return 'update_scheduled_task'; }

	public function getDescription(): string
	{
		return 'Change a scheduled task: title, schedule, its options (params keys merge into what is stored), status '
			. '(enabled / disabled / trashed, needs Edit State), priority, note, logging. The type can\'t change. Needs '
			. 'Edit on the task.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['id'],
			'properties'           => ['id' => ['type' => 'integer']] + $this->stFieldsSchema(),
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id  = $this->requirePositiveInt($arguments, 'id');
		$row = $this->stRow($id);

		if ($row === null) {
			return ToolResult::error('Nothing was saved. No scheduled task with id ' . $id . '.');
		}

		if (array_diff(array_keys($arguments), ['id', 'state']) !== []) {
			$this->requireCoreAction($actor, 'core.edit', 'com_scheduler.task.' . $id, 'edit scheduled task ' . $id);
		}

		if (array_key_exists('state', $arguments)) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_scheduler.task.' . $id, 'change the status of scheduled task ' . $id);
		}

		$params = json_decode((string) $row['params'], true) ?: [];

		foreach ((array) ($arguments['params'] ?? []) as $key => $value) {
			if ($value === null) {
				unset($params[$key]);
			} else {
				$params[$key] = $value;
			}
		}

		foreach (['individual_log', 'log_file'] as $key) {
			if (array_key_exists($key, $arguments)) {
				$params[$key] = is_bool($arguments[$key]) ? (int) $arguments[$key] : (string) $arguments[$key];
			}
		}

		return $this->stSave([
			'id'              => $id,
			'title'           => array_key_exists('title', $arguments) ? $this->requireString($arguments, 'title') : $row['title'],
			'state'           => array_key_exists('state', $arguments) ? self::$stStates[(string) $arguments['state']] : (int) $row['state'],
			'priority'        => (int) ($arguments['priority'] ?? $row['priority']),
			'note'            => (string) ($arguments['note'] ?? $row['note']),
			'execution_rules' => array_key_exists('schedule', $arguments)
				? $this->stRules((array) $arguments['schedule'])
				: (json_decode((string) $row['execution_rules'], true) ?: []),
			'params'          => $params,
		]);
	}
}
