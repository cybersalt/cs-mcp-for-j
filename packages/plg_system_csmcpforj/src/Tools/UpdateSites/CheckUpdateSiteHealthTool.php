<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\UpdateSites;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\User\User;
use Joomla\CMS\Version;
use Joomla\Registry\Registry;

/**
 * #11: fetch each enabled feed and say whether Joomla's updater can read it.
 * One vendor's broken feed stops Find Updates for the whole site ("Attempt to
 * assign property "version" on null"), so this names the culprit.
 *
 * Checks: HTTP status, size, well-formed XML, the root element Joomla expects
 * (<updates> for an extension feed, <extensionset> for a collection) and any
 * other element directly under the root before the first entry, the shape
 * that throws in Joomla\CMS\Updater\Update. Feeds are fetched without the
 * download key.
 */
final class CheckUpdateSiteHealthTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	private const MAX_SITES = 60;

	/** Seconds for the whole call. */
	private const TIME_BUDGET = 45;

	public function getName(): string { return 'check_update_site_health'; }

	public function getDescription(): string
	{
		return 'Fetch update feeds and report which ones Joomla can\'t read: HTTP status, size, whether the XML parses, the '
			. 'root element, and stray elements before the first entry (the malformation that breaks Find Updates for the '
			. 'whole site). Default: every enabled site (up to 60, about 45 seconds; the rest are listed to check in a second '
			. 'call); or pass update_site_ids. Reports problems first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'update_site_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => self::MAX_SITES],
				'timeout'         => ['type' => 'integer', 'minimum' => 2, 'maximum' => 30, 'description' => 'Seconds per feed (default 8).'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'check update sites');

		$ids     = isset($arguments['update_site_ids']) ? $this->usRequireIds($arguments) : [];
		$sites   = $this->usRows($ids, '', $ids === [] ? true : null, true);
		$skipped = max(0, count($sites) - self::MAX_SITES);
		$sites   = array_slice($sites, 0, self::MAX_SITES, true);
		$timeout = max(2, min(30, (int) ($arguments['timeout'] ?? 8)));
		// The User-Agent Joomla's own updater sends (UpdateAdapter): some feeds,
		// update.joomla.org among them, answer 403 to anything else.
		$http    = HttpFactory::getHttp(new Registry(['userAgent' => (new Version())->getUserAgent('Joomla', true, false)]));
		$out     = [];
		$later   = [];
		$stopAt  = microtime(true) + self::TIME_BUDGET;

		foreach ($sites as $site) {
			// AI apps give up on a call after a minute or so.
			if (microtime(true) + $timeout > $stopAt) {
				$later[] = $site['update_site_id'];
				continue;
			}

			$check = $this->usCheckFeed($http, $site['_location'], $site['type'], $timeout);

			// A healthy feed in brief; a broken one with everything known.
			$out[] = $check['ok'] && !isset($check['note'])
				? ['update_site_id' => $site['update_site_id'], 'name' => $site['name'], 'ok' => true, 'entries' => $check['entries'] ?? null]
				: ['update_site_id' => $site['update_site_id'], 'name' => $site['name'], 'location' => $site['location'], 'enabled' => $site['enabled']] + $check;
		}

		usort($out, static fn (array $a, array $b): int => ($a['ok'] <=> $b['ok']) ?: strcmp($a['name'], $b['name']));

		$bad = array_values(array_filter($out, static fn (array $r): bool => !$r['ok']));

		return ToolResult::json(['checked' => count($out), 'problems' => count($bad)]
			+ ($later !== [] ? ['not_checked_yet' => $later, 'not_checked_note' => 'Out of time; call again with these update_site_ids.'] : [])
			+ ($skipped > 0 ? ['not_checked' => $skipped . ' more enabled sites; pass update_site_ids to check them'] : [])
			+ ['feeds' => $out]);
	}

	private function usCheckFeed(object $http, string $url, string $type, int $timeout): array
	{
		if (!preg_match('#^https?://#i', $url)) {
			return ['ok' => false, 'problem' => 'The location is not an http(s) address.'];
		}

		// Joomla's own core updates (5.1+) come from a signed TUF repository,
		// which Joomla Update checks itself; it is not an XML feed.
		if ($type === 'tuf') {
			return ['ok' => true, 'note' => 'A signed TUF repository (Joomla\'s own core updates), not an XML feed: check it with check_joomla_update.'];
		}

		$expect = $type === 'collection' ? ['extensionset', 'extension'] : ['updates', 'update'];

		try {
			$response = $http->get($url, [], $timeout);
		} catch (\Throwable $e) {
			return ['ok' => false, 'problem' => 'Could not fetch it: ' . $this->usMaskLocation($e->getMessage())];
		}

		$status = (int) $response->getStatusCode();
		$body   = (string) $response->getBody();
		$result = ['http_status' => $status, 'bytes' => strlen($body)];

		if ($status < 200 || $status >= 300) {
			return ['ok' => false, 'problem' => 'The server answered HTTP ' . $status . '.'] + $result;
		}

		if (trim($body) === '') {
			return ['ok' => false, 'problem' => 'The feed is empty (zero bytes).'] + $result;
		}

		$previous = libxml_use_internal_errors(true);
		$xml      = simplexml_load_string($body, \SimpleXMLElement::class, LIBXML_NONET);
		$errors   = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($xml === false) {
			return ['ok' => false, 'problem' => 'Not well-formed XML: ' . trim((string) ($errors[0]->message ?? 'unknown error')) . ' (line ' . ($errors[0]->line ?? '?') . ').'] + $result;
		}

		$root                = $xml->getName();
		$result['root']      = $root;

		if ($root !== $expect[0]) {
			return ['ok' => false, 'problem' => 'The root element is <' . $root . '>; Joomla expects <' . $expect[0] . '> for a ' . ($type ?: 'extension') . ' feed.'] + $result;
		}

		$stray   = [];
		$entries = 0;

		foreach ($xml->children() as $child) {
			if ($child->getName() === $expect[1]) {
				$entries++;
			} elseif ($entries === 0) {
				$stray[] = $child->getName();
			}
		}

		$result['entries'] = $entries;

		if ($stray !== []) {
			return ['ok' => false, 'problem' => 'Element(s) <' . implode('>, <', array_unique($stray)) . '> come before the first <' . $expect[1]
				. '>; this breaks Find Updates for the whole site.'] + $result;
		}

		if ($entries === 0) {
			return ['ok' => true, 'note' => 'Readable, but it lists no <' . $expect[1] . '> entries.'] + $result;
		}

		return ['ok' => true] + $result;
	}
}
