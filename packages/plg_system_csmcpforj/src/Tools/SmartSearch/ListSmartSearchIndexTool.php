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

final class ListSmartSearchIndexTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'list_smart_search_index'; }

	public function getDescription(): string
	{
		return 'The items in the Smart Search index (Smart Search → Index): title, URL, content type, published in the '
			. 'index, the content\'s own state, access, language, when indexed. Filter by text, type or published.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search'    => ['type' => 'string', 'description' => 'Text in the title or URL.'],
				'type'      => ['type' => 'string', 'description' => 'Content type title, e.g. "Article", "Contact", "Category".'],
				'published' => ['type' => 'integer', 'enum' => [0, 1]],
				'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
				'offset'    => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_finder', 'see the Smart Search index');

		$db    = $this->db;
		$query = $db->getQuery(true)->from($db->quoteName('#__finder_links', 'l'))
			->join('LEFT', $db->quoteName('#__finder_types', 't') . ' ON ' . $db->quoteName('t.id') . ' = ' . $db->quoteName('l.type_id'));

		if (isset($arguments['search'])) {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $arguments['search']) . '%';
			$query->where('(' . $db->quoteName('l.title') . ' LIKE :s1 OR ' . $db->quoteName('l.url') . ' LIKE :s2)')->bind(':s1', $like)->bind(':s2', $like);
		}

		if (isset($arguments['type'])) {
			$type = (string) $arguments['type'];
			$query->where($db->quoteName('t.title') . ' = :type')->bind(':type', $type);
		}

		if (isset($arguments['published'])) {
			$published = (int) $arguments['published'];
			$query->where($db->quoteName('l.published') . ' = :pub')->bind(':pub', $published, ParameterType::INTEGER);
		}

		$total  = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();
		$limit  = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
		$offset = max(0, (int) ($arguments['offset'] ?? 0));

		$rows = $db->setQuery(
			$query->select([$db->quoteName('l.link_id', 'id'), $db->quoteName('l.title'), $db->quoteName('l.url'), $db->quoteName('t.title', 'type'),
				$db->quoteName('l.published'), $db->quoteName('l.state'), $db->quoteName('l.access'), $db->quoteName('l.language'), $db->quoteName('l.indexdate')])
				->order($db->quoteName('l.indexdate') . ' DESC'),
			$offset,
			$limit
		)->loadAssocList();

		return ToolResult::json(['total' => $total, 'count' => count($rows), 'items' => $rows]);
	}
}
