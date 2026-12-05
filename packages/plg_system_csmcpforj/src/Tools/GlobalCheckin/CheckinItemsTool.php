<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\GlobalCheckin;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Global Check-in's Check-in button, through com_checkin's own model so the
 * onAfterCheckin event fires. Narrower than the admin when asked: single rows
 * of one table (ids), which the admin can only do from each component's list.
 */
final class CheckinItemsTool extends AbstractTool
{
	use CoreAclTrait;
	use CheckinTrait;

	public function getName(): string { return 'checkin_items'; }

	public function getDescription(): string
	{
		return 'Check in (unlock) checked-out items, like System → Global Check-in. Pass "tables" (e.g. ["#__content"]) '
			. 'to check in everything in them, all: true for every table, or one "table" with "ids" for single rows. '
			. 'Someone still editing one of them loses the lock, as with the admin button.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'tables' => ['type' => 'array', 'items' => ['type' => 'string']],
				'all'    => ['type' => 'boolean'],
				'table'  => ['type' => 'string'],
				'ids'    => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 500],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_checkin', 'use Global Check-in');

		if (isset($arguments['table'], $arguments['ids'])) {
			$table = $this->checkinTable((string) $arguments['table']);
			$ids   = array_values(array_filter(array_map('intval', (array) $arguments['ids']), static fn (int $id): bool => $id > 0));

			if ($ids === []) {
				return ToolResult::error('Nothing was checked in. ids is empty.');
			}

			$db      = $this->db;
			$columns = $db->getTableColumns($table, false);
			$query   = $db->getQuery(true)->update($db->quoteName($table))
				->set($db->quoteName('checked_out') . ' = DEFAULT')
				->whereIn($db->quoteName(isset($columns['id']) ? 'id' : (string) array_key_first($columns)), $ids, ParameterType::INTEGER)
				->where($db->quoteName('checked_out') . ' > 0');

			$query->set($db->quoteName('checked_out_time') . ' = ' . (($columns['checked_out_time']->Null ?? 'YES') === 'YES' ? 'NULL' : $db->quote($db->getNullDate())));
			$db->setQuery($query)->execute();

			return ToolResult::json(['ok' => true, 'table' => $this->checkinShortName($table), 'checked_in' => $db->getAffectedRows()]);
		}

		if (!empty($arguments['all'])) {
			$tables = $this->checkinTables();
		} elseif (!empty($arguments['tables'])) {
			$tables = array_map(fn ($t): string => $this->checkinTable((string) $t), (array) $arguments['tables']);
		} else {
			return ToolResult::error('Nothing was checked in. Pass tables, all: true, or table with ids.');
		}

		$model = $this->getModel('com_checkin', 'Checkin');
		$count = (int) $model->checkin($tables);

		return ToolResult::json(['ok' => true, 'tables' => array_map(fn (string $t): string => $this->checkinShortName($t), $tables), 'checked_in' => $count]);
	}
}
