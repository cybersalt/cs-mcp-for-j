<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\GlobalCheckin;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Factory;

/**
 * The tables Global Check-in works on: this site's tables (its prefix) that
 * have checked_out and checked_out_time, as CheckinModel picks them.
 */
trait CheckinTrait
{
	/** @return array<int, string> Full table names. */
	private function checkinTables(): array
	{
		$db     = $this->db;
		$prefix = (string) Factory::getApplication()->get('dbprefix');
		$out    = [];

		foreach ($db->getTableList() as $table) {
			if (stripos($table, $prefix) !== 0) {
				continue;
			}

			$columns = $db->getTableColumns($table, false);

			if (isset($columns['checked_out'], $columns['checked_out_time'])) {
				$out[] = $table;
			}
		}

		return $out;
	}

	/** A table name as given ("#__content", "content" or the full name) → the full name, if Global Check-in covers it. */
	private function checkinTable(string $name): string
	{
		$prefix = (string) Factory::getApplication()->get('dbprefix');
		$name   = trim($name);
		$full   = str_starts_with($name, '#__') ? $prefix . substr($name, 3) : (stripos($name, $prefix) === 0 ? $name : $prefix . $name);

		foreach ($this->checkinTables() as $table) {
			if (strcasecmp($table, $full) === 0) {
				return $table;
			}
		}

		throw new McpException(-32602, 'No table "' . $name . '" with checked-out items support. list_checked_out_items lists them.');
	}

	private function checkinShortName(string $table): string
	{
		$prefix = (string) Factory::getApplication()->get('dbprefix');

		return '#__' . substr($table, strlen($prefix));
	}
}
