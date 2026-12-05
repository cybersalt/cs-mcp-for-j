<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Banners;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

final class ListBannerTracksTool extends AbstractTool
{
	use CoreAclTrait;
	use BannerTracksTrait;

	public function getName(): string { return 'list_banner_tracks'; }

	public function getDescription(): string
	{
		return 'Banner impressions and clicks from Banners → Tracks, per banner per hour, with totals. Filter by banner, '
			. 'client, category, type and dates. Tracks are only recorded for banners or clients with tracking on. '
			. 'group_by "banner" or "day" sums them instead of listing each hour.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => $this->tracksFilterSchema() + [
				'group_by' => ['type' => 'string', 'enum' => ['hour', 'day', 'banner'], 'description' => 'Default hour (each row).'],
				'limit'    => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000, 'description' => 'Default 100.'],
				'offset'   => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_banners', 'see banner tracks');

		$db      = $this->db;
		$base    = $this->tracksQuery($arguments);
		$type    = 'CASE WHEN ' . $db->quoteName('t.track_type') . ' = 2 THEN ' . $db->quote('clicks') . ' ELSE ' . $db->quote('impressions') . ' END';
		$groupBy = (string) ($arguments['group_by'] ?? 'hour');
		$limit   = max(1, min(1000, (int) ($arguments['limit'] ?? 100)));
		$offset  = max(0, (int) ($arguments['offset'] ?? 0));

		$totals = $db->setQuery((clone $base)
			->select([$type . ' AS ' . $db->quoteName('type'), 'SUM(' . $db->quoteName('t.count') . ') AS ' . $db->quoteName('total')])
			->group($db->quoteName('t.track_type')))->loadAssocList('type', 'total');

		$query = clone $base;

		if ($groupBy === 'banner') {
			$query->select([$db->quoteName('t.banner_id'), $db->quoteName('b.name', 'banner_name'), $type . ' AS ' . $db->quoteName('type'),
				'SUM(' . $db->quoteName('t.count') . ') AS ' . $db->quoteName('count')])
				->group([$db->quoteName('t.banner_id'), $db->quoteName('b.name'), $db->quoteName('t.track_type')])
				->order($db->quoteName('count') . ' DESC');
		} elseif ($groupBy === 'day') {
			$day = 'DATE(' . $db->quoteName('t.track_date') . ')';
			$query->select([$day . ' AS ' . $db->quoteName('day'), $type . ' AS ' . $db->quoteName('type'),
				'SUM(' . $db->quoteName('t.count') . ') AS ' . $db->quoteName('count')])
				->group([$day, $db->quoteName('t.track_type')])
				->order($db->quoteName('day') . ' DESC');
		} else {
			$query->select([$db->quoteName('t.track_date'), $db->quoteName('t.banner_id'), $db->quoteName('b.name', 'banner_name'),
				$type . ' AS ' . $db->quoteName('type'), $db->quoteName('t.count')])
				->order($db->quoteName('t.track_date') . ' DESC');
		}

		$rows = $db->setQuery($query, $offset, $limit)->loadAssocList();

		return ToolResult::json([
			'totals' => ['impressions' => (int) ($totals['impressions'] ?? 0), 'clicks' => (int) ($totals['clicks'] ?? 0)],
			'count'  => count($rows),
			'limit'  => $limit,
			'offset' => $offset,
			'tracks' => $rows,
		]);
	}
}
