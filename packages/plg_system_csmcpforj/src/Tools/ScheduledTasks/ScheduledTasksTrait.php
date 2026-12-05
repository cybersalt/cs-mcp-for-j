<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\ScheduledTasks;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\Database\ParameterType;

/**
 * System → Scheduled Tasks (com_scheduler). Permissions as in the admin:
 * Create on the component; Edit, Edit State, Delete and Test Run on each task.
 *
 * A schedule here is a plain object, turned into the form's execution_rules
 * that TaskModel::save() expects (it builds cron_rules and next_execution).
 */
trait ScheduledTasksTrait
{
	use CoreAclTrait;

	private static array $stStates = ['enabled' => 1, 'disabled' => 0, 'trashed' => -2];

	private function stScheduleSchema(): array
	{
		$list = static fn (string $d): array => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => $d];

		return [
			'type'        => 'object',
			'description' => 'When it runs. rule: "interval-minutes" / "-hours" / "-days" / "-months" with interval, '
				. '"cron-expression" with cron, or "manual" (only when run by hand). exec_day + exec_time (UTC) set the basis '
				. 'for intervals of days or months.',
			'required'    => ['rule'],
			'properties'  => [
				'rule'      => ['type' => 'string', 'enum' => ['interval-minutes', 'interval-hours', 'interval-days', 'interval-months', 'cron-expression', 'manual']],
				'interval'  => ['type' => 'integer', 'minimum' => 1],
				'exec_day'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 31],
				'exec_time' => ['type' => 'string', 'description' => '"HH:MM", UTC.'],
				'cron'      => [
					'type'                 => 'object',
					'description'          => 'Lists of values; leave a list out for "every".',
					'properties'           => [
						'minutes'    => $list('0-59'),
						'hours'      => $list('0-23'),
						'days_month' => $list('1-31'),
						'months'     => $list('1-12'),
						'days_week'  => $list('1-7, Monday = 1'),
					],
					'additionalProperties' => false,
				],
			],
			'additionalProperties' => false,
		];
	}

	/** The plain schedule → TaskModel's execution_rules. */
	private function stRules(array $schedule): array
	{
		$rule = (string) ($schedule['rule'] ?? '');

		if (!in_array($rule, ['interval-minutes', 'interval-hours', 'interval-days', 'interval-months', 'cron-expression', 'manual'], true)) {
			throw new McpException(-32602, 'Nothing was saved. schedule.rule is missing or unknown.');
		}

		$time = (string) ($schedule['exec_time'] ?? gmdate('H:i'));

		if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
			throw new McpException(-32602, 'Nothing was saved. schedule.exec_time must be "HH:MM".');
		}

		$rules = [
			'rule-type' => $rule,
			'exec-day'  => sprintf('%02d', (int) ($schedule['exec_day'] ?? gmdate('d'))),
			'exec-time' => $time,
		];

		if (str_starts_with($rule, 'interval-')) {
			$interval = (int) ($schedule['interval'] ?? 0);

			if ($interval < 1) {
				throw new McpException(-32602, 'Nothing was saved. An interval rule needs schedule.interval (1 or more).');
			}

			$rules[$rule] = (string) $interval;
		}

		if ($rule === 'cron-expression') {
			$ranges = ['minutes' => [0, 59], 'hours' => [0, 23], 'days_month' => [1, 31], 'months' => [1, 12], 'days_week' => [1, 7]];
			$cron   = (array) ($schedule['cron'] ?? []);
			$rules['cron-expression'] = [];

			foreach ($ranges as $key => [$min, $max]) {
				$values = isset($cron[$key]) ? array_values(array_unique(array_map('intval', (array) $cron[$key]))) : range($min, $max);

				foreach ($values as $v) {
					if ($v < $min || $v > $max) {
						throw new McpException(-32602, 'Nothing was saved. schedule.cron.' . $key . ' values must be ' . $min . '-' . $max . '.');
					}
				}

				$rules['cron-expression'][$key] = array_map('strval', $values ?: range($min, $max));
			}
		}

		return $rules;
	}

	private function stRow(int $id): ?array
	{
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__scheduler_tasks'))
			->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadAssoc();

		return is_array($row) ? $row : null;
	}

	private function stOut(array $row): array
	{
		foreach (['execution_rules', 'cron_rules', 'params'] as $column) {
			$row[$column] = json_decode((string) ($row[$column] ?? ''), true) ?: new \stdClass();
		}

		$row['status'] = (string) (array_search((int) $row['state'], self::$stStates, true) ?: $row['state']);

		return $row;
	}

	/** The routines task plugins offer, by id. */
	private function stTypes(): array
	{
		$out = [];

		foreach (\Joomla\Component\Scheduler\Administrator\Helper\SchedulerHelper::getTaskOptions()->options as $option) {
			$out[(string) $option->id] = ['id' => (string) $option->id, 'title' => (string) $option->title, 'description' => strip_tags((string) $option->desc)];
		}

		return $out;
	}
}
