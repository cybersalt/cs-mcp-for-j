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

/** Smart Search → Statistics: what visitors searched for, how often, how many results. */
final class ListSmartSearchSearchesTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'list_smart_search_searches'; }

	public function getDescription(): string
	{
		return 'What visitors searched for with Smart Search: the phrase, how many times, and how many results it found '
			. '(0 = content they wanted but didn\'t find). Most searched first, or sort "no_results". Only collected when '
			. 'Gather Search Statistics is on in Smart Search Options. reset_smart_search_searches clears them.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search' => ['type' => 'string'],
				'sort'   => ['type' => 'string', 'enum' => ['hits', 'no_results', 'phrase']],
				'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_finder', 'see Smart Search statistics');

		$db    = $this->db;
		$query = $db->getQuery(true)->select($db->quoteName(['searchterm', 'hits', 'results']))->from($db->quoteName('#__finder_logging'));

		if (isset($arguments['search'])) {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $arguments['search']) . '%';
			$query->where($db->quoteName('searchterm') . ' LIKE :s')->bind(':s', $like);
		}

		$query->order(match ((string) ($arguments['sort'] ?? 'hits')) {
			'no_results' => $db->quoteName('results') . ' ASC, ' . $db->quoteName('hits') . ' DESC',
			'phrase'     => $db->quoteName('searchterm') . ' ASC',
			default      => $db->quoteName('hits') . ' DESC',
		});

		$rows = $db->setQuery($query, 0, max(1, min(500, (int) ($arguments['limit'] ?? 50))))->loadAssocList();

		return ToolResult::json([
			'gathering' => (bool) ComponentHelper::getParams('com_finder')->get('gather_search_statistics', 0),
			'count'     => count($rows),
			'searches'  => $rows,
		]);
	}
}
