<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\SmartSearch;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class ListSmartSearchFiltersTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'list_smart_search_filters'; }

	public function getDescription(): string
	{
		return 'Smart Search filters (Smart Search → Search Filters): saved sets of content map nodes a search page or '
			. 'module can be limited to. Each with its nodes (id, title, branch), status and options. Pass id for one.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_finder', 'see Smart Search filters');

		$db    = $this->db;
		$query = $db->getQuery(true)->select('*')->from($db->quoteName('#__finder_filters'))->order($db->quoteName('title'));

		if (isset($arguments['id'])) {
			$id = (int) $arguments['id'];
			$query->where($db->quoteName('filter_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
		}

		$out = [];

		foreach ($db->setQuery($query)->loadAssocList() as $row) {
			$ids   = array_values(array_filter(array_map('intval', explode(',', (string) $row['data']))));
			$nodes = $ids === [] ? [] : $db->setQuery(
				$db->getQuery(true)->select([$db->quoteName('t.id'), $db->quoteName('t.title'), $db->quoteName('p.title', 'branch')])
					->from($db->quoteName('#__finder_taxonomy', 't'))
					->join('LEFT', $db->quoteName('#__finder_taxonomy', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('t.parent_id'))
					->whereIn($db->quoteName('t.id'), $ids)
			)->loadAssocList();

			$out[] = [
				'id'       => (int) $row['filter_id'],
				'title'    => (string) $row['title'],
				'alias'    => (string) $row['alias'],
				'state'    => (int) $row['state'],
				'nodes'    => $nodes,
				'params'   => json_decode((string) $row['params'], true) ?: new \stdClass(),
				'created'  => (string) $row['created'],
				'modified' => (string) $row['modified'],
			];
		}

		if (isset($arguments['id']) && $out === []) {
			return ToolResult::error('No Smart Search filter with id ' . (int) $arguments['id'] . '.');
		}

		return ToolResult::json(['count' => count($out), 'filters' => $out]);
	}
}
