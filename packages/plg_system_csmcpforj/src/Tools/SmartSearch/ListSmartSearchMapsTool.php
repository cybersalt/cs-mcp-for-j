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

/**
 * Smart Search → Content Maps: the taxonomy the indexer builds (branches such
 * as Type, Category, Author, Language, and their nodes). Filters are made of
 * node ids from here.
 */
final class ListSmartSearchMapsTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'list_smart_search_maps'; }

	public function getDescription(): string
	{
		return 'Smart Search content maps: the branches (Type, Category, Author, Language, …) and, with branch_id, their '
			. 'nodes (e.g. each category), with how many indexed items each has and whether it is published. Node ids are '
			. 'what search filters are made of.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'branch_id' => ['type' => 'integer', 'description' => 'List this branch\'s nodes.'],
				'search'    => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_finder', 'see Smart Search content maps');

		$db     = $this->db;
		$parent = (int) ($arguments['branch_id'] ?? 1);
		$query  = $db->getQuery(true)
			->select([$db->quoteName('t.id'), $db->quoteName('t.title'), $db->quoteName('t.state'), $db->quoteName('t.access'), $db->quoteName('t.language'),
				'(SELECT COUNT(*) FROM ' . $db->quoteName('#__finder_taxonomy_map', 'm') . ' WHERE ' . $db->quoteName('m.node_id') . ' = ' . $db->quoteName('t.id') . ') AS ' . $db->quoteName('items'),
				'(SELECT COUNT(*) FROM ' . $db->quoteName('#__finder_taxonomy', 'c') . ' WHERE ' . $db->quoteName('c.parent_id') . ' = ' . $db->quoteName('t.id') . ') AS ' . $db->quoteName('nodes')])
			->from($db->quoteName('#__finder_taxonomy', 't'))
			->where($db->quoteName('t.parent_id') . ' = :parent')->bind(':parent', $parent, ParameterType::INTEGER)
			->order($db->quoteName('t.title'));

		if (isset($arguments['search'])) {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $arguments['search']) . '%';
			$query->where($db->quoteName('t.title') . ' LIKE :s')->bind(':s', $like);
		}

		$rows = $db->setQuery($query, 0, 500)->loadAssocList();

		return ToolResult::json([$parent === 1 ? 'branches' : 'nodes' => $rows, 'count' => count($rows)] + ($parent === 1 ? [] : ['branch_id' => $parent]));
	}
}
