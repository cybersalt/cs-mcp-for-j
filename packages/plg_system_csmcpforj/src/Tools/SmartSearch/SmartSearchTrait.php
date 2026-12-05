<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\SmartSearch;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;

/**
 * Components → Smart Search (com_finder). The admin's permissions: Access to
 * read, Edit State to publish / unpublish index items and content maps,
 * Delete to delete them, purge or reset statistics; filters as items.
 */
trait SmartSearchTrait
{
	use CoreAclTrait;

	private function ssIds(array $arguments): array
	{
		return array_values(array_unique(array_filter(array_map('intval', array_merge(
			isset($arguments['id']) ? [$arguments['id']] : [],
			(array) ($arguments['ids'] ?? [])
		)), static fn (int $id): bool => $id > 0)));
	}

	/** Enabled Smart Search plugins, and the Content - Smart Search plugin that indexes on save. */
	private function ssPlugins(): array
	{
		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName(['extension_id', 'folder', 'element', 'enabled']))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where('(' . $db->quoteName('folder') . ' = ' . $db->quote('finder') . ' OR (' . $db->quoteName('folder') . ' = '
					. $db->quote('content') . ' AND ' . $db->quoteName('element') . ' = ' . $db->quote('finder') . '))')
		)->loadAssocList();

		$out = ['content_plugin' => null, 'finder_plugins' => []];

		foreach ($rows as $row) {
			$item = ['extension_id' => (int) $row['extension_id'], 'element' => (string) $row['element'], 'enabled' => (bool) $row['enabled']];

			if ($row['folder'] === 'content') {
				$out['content_plugin'] = $item;
			} else {
				$out['finder_plugins'][] = $item;
			}
		}

		return $out;
	}
}
