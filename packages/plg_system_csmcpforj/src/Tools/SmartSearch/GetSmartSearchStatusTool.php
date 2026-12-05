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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

final class GetSmartSearchStatusTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'get_smart_search_status'; }

	public function getDescription(): string
	{
		return 'Smart Search at a glance: items indexed (by content type), terms, content maps, filters, whether the '
			. 'Content - Smart Search plugin is on (it keeps the index current when content is saved) and which Smart '
			. 'Search plugins are enabled, plus whether search logging is on. index_smart_search builds the index.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_finder', 'see Smart Search');

		$stats = $this->getModel('com_finder', 'Statistics')->getData();
		$db    = $this->db;

		return ToolResult::json([
			'indexed_items'   => (int) $stats->link_count,
			'by_type'         => array_map(static fn ($t): array => ['type' => (string) $t->type_title, 'items' => (int) $t->link_count], (array) $stats->type_list),
			'terms'           => (int) $stats->term_count,
			'map_branches'    => (int) $stats->taxonomy_branch_count,
			'map_nodes'       => (int) $stats->taxonomy_node_count,
			'filters'         => (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__finder_filters')))->loadResult(),
			'logging_searches' => (bool) ComponentHelper::getParams('com_finder')->get('gather_search_statistics', 0),
			'plugins'         => $this->ssPlugins(),
		]);
	}
}
