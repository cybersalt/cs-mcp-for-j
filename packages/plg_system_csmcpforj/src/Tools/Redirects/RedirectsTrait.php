<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Redirects;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Uri\Uri;

/**
 * Shared by the Redirects tools (com_redirect, #77). Rows live in
 * #__redirect_links; saving goes through com_redirect's Link model and table,
 * so the same checks run as in Components → Redirects (old URL required, not
 * the same as the new one, no duplicate old URL).
 *
 * How the System - Redirect plugin matches: old_url is compared with the full
 * URL and with the path (+ query) of the request, so "/old-page" and
 * "https://example.com/old-page" both work. It only sends 301 unless
 * Redirects → Options → Advanced Mode is on.
 */
trait RedirectsTrait
{
	private static array $redirectStates = ['published' => 1, 'unpublished' => 0, 'archived' => 2, 'trashed' => -2];

	private function redirectRow(int $id): ?array
	{
		$db  = $this->db;
		$row = $db->setQuery(
			$db->getQuery(true)
				->select('*')
				->from($db->quoteName('#__redirect_links'))
				->where($db->quoteName('id') . ' = :id')
				->bind(':id', $id, \Joomla\Database\ParameterType::INTEGER)
		)->loadAssoc();

		return is_array($row) ? $this->redirectOut($row) : null;
	}

	private function redirectOut(array $row): array
	{
		$state = (int) $row['published'];

		return [
			'id'            => (int) $row['id'],
			'old_url'       => (string) $row['old_url'],
			'new_url'       => (string) ($row['new_url'] ?? ''),
			'header'        => (int) ($row['header'] ?? 301),
			'published'     => $state,
			'status'        => (string) (array_search($state, self::$redirectStates, true) ?: $state),
			'hits'          => (int) $row['hits'],
			'referer'       => (string) ($row['referer'] ?? ''),
			'comment'       => (string) ($row['comment'] ?? ''),
			'created_date'  => (string) ($row['created_date'] ?? ''),
			'modified_date' => (string) ($row['modified_date'] ?? ''),
		];
	}

	/**
	 * Refuse an old URL that already has a redirect as the same address in the
	 * other form: the plugin stores collected 404s as full URLs
	 * ("https://example.com/old-page") while people type paths ("/old-page").
	 * com_redirect's own check compares the text exactly, so it would accept
	 * both, and the plugin would then use whichever it finds first.
	 * Compared case-insensitively, as the plugin does.
	 */
	private function redirectCheckSameAddress(string $oldUrl, int $exceptId): void
	{
		$oldUrl = trim(rawurldecode($oldUrl));
		$host   = (string) Uri::getInstance(Uri::root())->toString(['host', 'port']);
		$forms  = [$oldUrl];
		$path   = null;

		// A request's path already includes any subfolder the site lives in,
		// so the full form is just scheme + host + path.
		if (str_starts_with($oldUrl, '/')) {
			$path = $oldUrl;
		} elseif ($host !== '' && preg_match('#^https?://([^/?\#]+)(.*)$#i', $oldUrl, $m) && strcasecmp($m[1], $host) === 0) {
			$path = $m[2] === '' ? '/' : $m[2];
		}

		if ($path !== null && $host !== '') {
			$forms = array_merge($forms, [$path, 'https://' . $host . $path, 'http://' . $host . $path]);
		}

		$forms = array_values(array_unique(array_map('strtolower', $forms)));
		$db    = $this->db;
		$row   = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['id', 'old_url']))
				->from($db->quoteName('#__redirect_links'))
				->whereIn('LOWER(' . $db->quoteName('old_url') . ')', $forms, \Joomla\Database\ParameterType::STRING)
				->where($db->quoteName('id') . ' != ' . $exceptId),
			0,
			1
		)->loadAssoc();

		if (is_array($row)) {
			throw new \InvalidArgumentException('Redirect ' . (int) $row['id'] . ' already covers this address (as "'
				. $row['old_url'] . '"). Change that one with update_redirect instead.');
		}
	}

	private function redirectAdvancedMode(): bool
	{
		return (bool) ComponentHelper::getParams('com_redirect')->get('mode', 0);
	}

	/**
	 * Without Advanced Mode the plugin sends 301 whatever is stored, so any
	 * other code would be a silent lie; with it, 3xx needs a new URL and
	 * 4xx/5xx (e.g. 410 Gone) don't.
	 */
	private function redirectCheckHeader(int $header, string $newUrl): void
	{
		if ($header === 301) {
			return;
		}

		if (!$this->redirectAdvancedMode()) {
			throw new \InvalidArgumentException('Nothing was saved. header ' . $header . ' needs Advanced Mode in Redirects → Options; '
				. 'without it Joomla always sends 301. Leave header out (301), or switch Advanced Mode on first.');
		}

		if ($header < 300 || $header > 599) {
			throw new \InvalidArgumentException('Nothing was saved. header must be an HTTP status code from 300 to 599.');
		}

		if ($header < 400 && trim($newUrl) === '') {
			throw new \InvalidArgumentException('Nothing was saved. A ' . $header . ' redirect needs a new_url.');
		}
	}
}
