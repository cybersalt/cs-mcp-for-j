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

/**
 * Banners → Tracks → Delete Tracks: deletes the tracks matching the filters.
 * With no filter that is every track, so that needs all: true as well.
 */
final class DeleteBannerTracksTool extends AbstractTool
{
	use CoreAclTrait;
	use BannerTracksTrait;

	public function getName(): string { return 'delete_banner_tracks'; }

	public function getDescription(): string
	{
		return 'Delete banner tracks (impression and click history) for good, like Banners → Tracks → Delete Tracks. '
			. 'Deletes what the filters match; with no filter pass all: true to delete every track. The banners\' own '
			. 'click and impression counts are not changed (update_banner resets those). Cannot be undone.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => $this->tracksFilterSchema() + ['all' => ['type' => 'boolean', 'description' => 'Needed to delete with no filter.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_banners', 'delete banner tracks');

		$filters = array_diff(array_keys($arguments), ['all']);

		if ($filters === [] && ($arguments['all'] ?? null) !== true) {
			return ToolResult::error('Nothing was deleted. Pass a filter, or all: true to delete every banner track.');
		}

		$db   = $this->db;
		$keys = $db->setQuery($this->tracksQuery($arguments)
			->select($db->quoteName(['t.track_date', 't.track_type', 't.banner_id'])))->loadAssocList();

		$deleted = 0;

		foreach (array_chunk($keys, 200) as $chunk) {
			$or = [];

			foreach ($chunk as $key) {
				$or[] = '(' . $db->quoteName('track_date') . ' = ' . $db->quote($key['track_date'])
					. ' AND ' . $db->quoteName('track_type') . ' = ' . (int) $key['track_type']
					. ' AND ' . $db->quoteName('banner_id') . ' = ' . (int) $key['banner_id'] . ')';
			}

			$db->setQuery($db->getQuery(true)->delete($db->quoteName('#__banner_tracks'))->where(implode(' OR ', $or)))->execute();
			$deleted += $db->getAffectedRows();
		}

		return ToolResult::json(['ok' => true, 'deleted' => $deleted]);
	}
}
