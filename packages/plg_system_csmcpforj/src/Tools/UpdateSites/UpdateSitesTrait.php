<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\UpdateSites;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;

/**
 * Shared by the update-site tools (#11): System → Update Sites, with each
 * site's extensions joined in. The join is the point: Joomla fetches a feed
 * whatever the state of the extension it belongs to, so "extension off, feed
 * still checked" has to be visible at a glance.
 *
 * Download keys (extra_query) are never returned, only whether one is set,
 * and neither is a key some vendors put in the feed address itself
 * (…&dlid=…): those query values are masked.
 */
trait UpdateSitesTrait
{
	/**
	 * @param bool $raw Add the unmasked address as "_location", for fetching it.
	 *
	 * @return array<int, array<string, mixed>> Keyed by update_site_id.
	 */
	private function usRows(array $ids = [], string $search = '', ?bool $enabled = null, bool $raw = false): array
	{
		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['update_site_id', 'name', 'type', 'location', 'enabled', 'last_check_timestamp', 'extra_query']))
			->from($db->quoteName('#__update_sites'))
			->order($db->quoteName('name'));

		if ($ids !== []) {
			$query->where($db->quoteName('update_site_id') . ' IN (' . implode(',', array_map('intval', $ids)) . ')');
		}

		if ($search !== '') {
			$like = '%' . $search . '%';
			$query->where('(' . $db->quoteName('name') . ' LIKE ' . $db->quote($like) . ' OR ' . $db->quoteName('location') . ' LIKE ' . $db->quote($like) . ')');
		}

		if ($enabled !== null) {
			$query->where($db->quoteName('enabled') . ' = ' . ($enabled ? 1 : 0));
		}

		$sites = [];

		foreach ($db->setQuery($query)->loadAssocList() as $row) {
			$id         = (int) $row['update_site_id'];
			$sites[$id] = [
				'update_site_id'   => $id,
				'name'             => (string) $row['name'],
				'type'             => (string) $row['type'],
				'location'         => $this->usMaskLocation((string) $row['location']),
				'enabled'          => (bool) $row['enabled'],
				'last_checked'     => (int) $row['last_check_timestamp'] > 0 ? gmdate('Y-m-d H:i:s', (int) $row['last_check_timestamp']) . ' UTC' : null,
				'download_key_set' => trim((string) $row['extra_query']) !== '',
				'extensions'       => [],
				'pending_updates'  => 0,
			] + ($raw ? ['_location' => (string) $row['location']] : []);
		}

		if ($sites === []) {
			return [];
		}

		$in   = implode(',', array_keys($sites));
		$exts = $db->setQuery($db->getQuery(true)
			->select($db->quoteName(['use.update_site_id', 'e.extension_id', 'e.name', 'e.type', 'e.element', 'e.folder', 'e.client_id', 'e.enabled', 'e.state']))
			->from($db->quoteName('#__update_sites_extensions', 'use'))
			->join('LEFT', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('use.extension_id'))
			->where($db->quoteName('use.update_site_id') . ' IN (' . $in . ')'))->loadAssocList();

		foreach ($exts as $e) {
			$sites[(int) $e['update_site_id']]['extensions'][] = $e['extension_id'] === null ? ['missing' => true] : [
				'extension_id' => (int) $e['extension_id'],
				'name'         => (string) $e['name'],
				'type'         => (string) $e['type'],
				'element'      => (string) $e['element'],
				'folder'       => (string) $e['folder'],
				'enabled'      => (bool) $e['enabled'],
				'discovered'   => (int) $e['state'] === -1,
			];
		}

		$pending = $db->setQuery($db->getQuery(true)->select([$db->quoteName('update_site_id'), 'COUNT(*) AS n'])->from($db->quoteName('#__updates'))
			->where($db->quoteName('update_site_id') . ' IN (' . $in . ')')->group($db->quoteName('update_site_id')))->loadAssocList('update_site_id', 'n');
		$core    = $this->usCoreIds();

		foreach ($sites as $id => &$site) {
			$site['pending_updates'] = (int) ($pending[$id] ?? 0);
			$site['joomla_core']     = in_array($id, $core, true);
			$live                    = array_filter($site['extensions'], static fn (array $e): bool => !empty($e['enabled']));

			if ($site['enabled'] && $live === []) {
				$site['warning'] = $site['extensions'] === [] || isset($site['extensions'][0]['missing'])
					? 'The feed is still checked, but its extension is no longer installed.'
					: 'The feed is still checked although its extension is disabled.';
			}
		}

		return $sites;
	}

	/** The address with key-like query values (dlid, key, token, …) replaced by ***. */
	private function usMaskLocation(string $location): string
	{
		return (string) preg_replace('/([?&](?:[a-z_]*(?:dlid|key|token|download_?id|licen[cs]e|pass|secret)[a-z_]*)=)[^&#]+/i', '$1***', $location);
	}

	/** Joomla's own update sites (core, en-GB, Joomla Update), as UpdatesitesModel protects them. */
	private function usCoreIds(): array
	{
		$db = $this->db;

		return array_map('intval', $db->setQuery($db->getQuery(true)
			->select($db->quoteName('use.update_site_id'))
			->from($db->quoteName('#__update_sites_extensions', 'use'))
			->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('use.extension_id'))
			->where('((' . $db->quoteName('e.type') . ' = ' . $db->quote('file') . ' AND ' . $db->quoteName('e.element') . ' = ' . $db->quote('joomla') . ')'
				. ' OR (' . $db->quoteName('e.type') . ' = ' . $db->quote('package') . ' AND ' . $db->quoteName('e.element') . ' = ' . $db->quote('pkg_en-GB') . ')'
				. ' OR (' . $db->quoteName('e.type') . ' = ' . $db->quote('component') . ' AND ' . $db->quoteName('e.element') . ' = ' . $db->quote('com_joomlaupdate') . '))'))
			->loadColumn());
	}

	/** @return int[] */
	private function usRequireIds(array $arguments): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['update_site_ids'] ?? [])))));

		if ($ids === []) {
			throw new McpException(-32602, 'Pass update_site_ids (from list_update_sites).');
		}

		$found   = array_keys($this->usRows($ids));
		$missing = array_diff($ids, $found);

		if ($missing !== []) {
			throw new McpException(-32602, 'No update site with id ' . implode(', ', $missing) . '.');
		}

		return $ids;
	}

	/** Joomla's queued messages since the last call, as plain text. */
	private function usMessages(): array
	{
		return array_values(array_filter(array_map(static fn (array $m): string => trim(strip_tags((string) $m['message'])), $this->app()->getMessageQueue(true))));
	}
}
