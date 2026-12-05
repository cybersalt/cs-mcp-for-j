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

/**
 * System → Global Check-in: which tables have checked-out (locked) items.
 * With a table, the locked rows themselves, who holds them and since when,
 * which the admin screen doesn't show.
 */
final class ListCheckedOutItemsTool extends AbstractTool
{
	use CoreAclTrait;
	use CheckinTrait;

	public function getName(): string { return 'list_checked_out_items'; }

	public function getDescription(): string
	{
		return 'System → Global Check-in: the database tables that have checked-out (locked) items and how many. With '
			. '"table" (e.g. "#__content" or "content"), the locked rows: id, title, who has them checked out and since '
			. 'when. Check them in with checkin_items.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'table' => ['type' => 'string', 'description' => 'One table, to list its locked rows.'],
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Rows for a table. Default 100.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_checkin', 'use Global Check-in');

		$db = $this->db;

		if (!isset($arguments['table'])) {
			$tables = [];

			foreach ($this->checkinTables() as $table) {
				$count = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName($table))
					->where($db->quoteName('checked_out') . ' > 0'))->loadResult();

				if ($count > 0) {
					$tables[] = ['table' => $this->checkinShortName($table), 'checked_out' => $count];
				}
			}

			return ToolResult::json(['tables' => $tables, 'total_items' => array_sum(array_column($tables, 'checked_out'))]);
		}

		$table   = $this->checkinTable((string) $arguments['table']);
		$columns = $db->getTableColumns($table, false);
		$key     = isset($columns['id']) ? 'id' : (string) array_key_first($columns);
		$label   = array_values(array_intersect(['title', 'name', 'subject', 'alias'], array_keys($columns)))[0] ?? null;
		$limit   = max(1, min(500, (int) ($arguments['limit'] ?? 100)));

		$select = [$db->quoteName('t.' . $key, 'id'), $db->quoteName('t.checked_out'), $db->quoteName('t.checked_out_time'),
			$db->quoteName('u.name', 'checked_out_by'), $db->quoteName('u.username', 'checked_out_username')];

		if ($label !== null) {
			$select[] = $db->quoteName('t.' . $label, 'title');
		}

		$rows = $db->setQuery(
			$db->getQuery(true)->select($select)->from($db->quoteName($table, 't'))
				->join('LEFT', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('t.checked_out'))
				->where($db->quoteName('t.checked_out') . ' > 0')
				->order($db->quoteName('t.checked_out_time') . ' DESC'),
			0,
			$limit
		)->loadAssocList();

		return ToolResult::json(['table' => $this->checkinShortName($table), 'count' => count($rows), 'items' => $rows]);
	}
}
