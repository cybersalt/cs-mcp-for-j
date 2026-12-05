<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Redirects;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * One redirect, or many in one call (a language move or a new URL structure
 * often needs dozens). Each row is saved through com_redirect's Link model on
 * its own, so one bad row doesn't stop the others; the answer lists each.
 */
final class CreateRedirectTool extends AbstractTool
{
	use CoreAclTrait;
	use RedirectsTrait;

	private const MAX_ROWS = 500;

	public function getName(): string { return 'create_redirect'; }

	public function getDescription(): string
	{
		return 'Add a redirect in Components → Redirects: old_url → new_url. old_url can be a path ("/old-page") or a full '
			. 'URL. For many at once, pass "redirects": a list of {old_url, new_url, header, comment} (up to '
			. self::MAX_ROWS . '); each row is saved or refused on its own. The System - Redirect plugin must be enabled '
			. 'for redirects to work (get_redirect_status). header is 301 unless Advanced Mode is on in Redirects → '
			. 'Options. Refused: an old URL that already has a redirect, and old URL = new URL.';
	}

	public function getInputSchema(): array
	{
		$row = [
			'old_url' => ['type' => 'string', 'description' => 'The address to redirect from: a path ("/old-page") or a full URL.'],
			'new_url' => ['type' => 'string', 'description' => 'Where to send visitors: a path or a full URL.'],
			'header'  => ['type' => 'integer', 'description' => 'HTTP status code. Default 301. Others need Advanced Mode (e.g. 302, or 410 with no new_url).'],
			'comment' => ['type' => 'string'],
		];

		return [
			'type'       => 'object',
			'properties' => $row + [
				'published' => ['type' => 'integer', 'enum' => [1, 0, 2], 'description' => '1 enabled (default), 0 disabled, 2 archived. Needs Edit State.'],
				'redirects' => [
					'type'        => 'array',
					'maxItems'    => self::MAX_ROWS,
					'description' => 'Several redirects at once, instead of old_url/new_url.',
					'items'       => ['type' => 'object', 'required' => ['old_url'], 'properties' => $row, 'additionalProperties' => false],
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.create', 'com_redirect', 'add redirects');

		$canEditState = $actor->authorise('core.edit.state', 'com_redirect');

		if (array_key_exists('published', $arguments) && !$canEditState) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_redirect', 'set a redirect\'s status (leave published out and it is saved disabled)');
		}

		$published = array_key_exists('published', $arguments) ? (int) $arguments['published'] : ($canEditState ? 1 : 0);

		if (isset($arguments['redirects'])) {
			if (isset($arguments['old_url']) || isset($arguments['new_url'])) {
				return ToolResult::error('Nothing was saved. Pass either old_url/new_url or a "redirects" list, not both.');
			}

			$rows = is_array($arguments['redirects']) ? array_values($arguments['redirects']) : [];

			if ($rows === [] || count($rows) > self::MAX_ROWS) {
				return ToolResult::error('Nothing was saved. "redirects" needs 1 to ' . self::MAX_ROWS . ' rows.');
			}
		} else {
			$rows = [array_intersect_key($arguments, array_flip(['old_url', 'new_url', 'header', 'comment']))];
		}

		$results = [];
		$created = 0;

		foreach ($rows as $i => $row) {
			$result = ['old_url' => (string) ($row['old_url'] ?? '')];

			try {
				$result += $this->createOne(is_array($row) ? $row : [], $published);
				$created++;
			} catch (\Throwable $e) {
				$result += ['ok' => false, 'error' => $this->exceptionTextForClient($e, $actor)];
			}

			$results[] = $result;
		}

		if (count($rows) === 1) {
			$only = $results[0];

			return !empty($only['ok'])
				? ToolResult::json($only + ($published === 0 && !array_key_exists('published', $arguments)
					? ['note' => 'Saved disabled: enabling it needs Joomla\'s Edit State permission on Redirects.'] : []))
				: ToolResult::error('Nothing was saved. ' . $only['error']);
		}

		return ToolResult::json(['created' => $created, 'refused' => count($rows) - $created, 'results' => $results], $created === 0);
	}

	/** @return array{ok: true, id: int, new_url: string, header: int, published: int} */
	private function createOne(array $row, int $published): array
	{
		$unknown = array_diff(array_keys($row), ['old_url', 'new_url', 'header', 'comment']);

		if ($unknown !== []) {
			throw new \InvalidArgumentException('unknown key ' . implode(', ', $unknown) . '.');
		}

		$oldUrl = trim((string) ($row['old_url'] ?? ''));
		$newUrl = trim((string) ($row['new_url'] ?? ''));
		$header = isset($row['header']) ? (int) $row['header'] : 301;

		if ($oldUrl === '') {
			throw new \InvalidArgumentException('old_url is required.');
		}

		$this->redirectCheckHeader($header, $newUrl);
		$this->redirectCheckSameAddress($oldUrl, 0);

		$model  = $this->getModel('com_redirect', 'Link');
		$result = $this->saveAdminModel($model, [
			'id'        => 0,
			'old_url'   => $oldUrl,
			'new_url'   => $newUrl,
			'header'    => $header,
			'comment'   => (string) ($row['comment'] ?? ''),
			'published' => $published,
			'referer'   => '',
			'hits'      => 0,
		]);

		if ($result['id'] <= 0) {
			throw new \RuntimeException('com_redirect refused it: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		return ['ok' => true, 'id' => $result['id'], 'new_url' => $newUrl, 'header' => $header, 'published' => $published];
	}
}
