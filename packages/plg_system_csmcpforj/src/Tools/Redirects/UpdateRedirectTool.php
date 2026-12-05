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
 * Change one redirect, or point many at the same new URL (the admin's
 * "Update selected links to the following new URL"). Unlike that button it
 * enables them only when asked (published: 1), so a status change is never a
 * side effect. Status changes need Edit State, like Publish / Unpublish.
 *
 * @partial-save-safe LinkModel has no save() of its own; old_url, new_url and header (checked by LinkTable::check()) are backfilled from the stored row. Verified 2026-12-04.
 */
final class UpdateRedirectTool extends AbstractTool
{
	use CoreAclTrait;
	use RedirectsTrait;

	public function getName(): string { return 'update_redirect'; }

	public function getDescription(): string
	{
		return 'Change a redirect in Components → Redirects: old_url, new_url, header, comment or published (1 enabled, '
			. '0 disabled, 2 archived, -2 trashed). Only what you pass changes. With "ids" instead of "id", the same '
			. 'new_url / comment / header / published is set on all of them, e.g. to send several collected 404s to '
			. 'one page (old_url can\'t be set that way). Collected 404s are disabled: add published: 1 so the '
			. 'redirect works. Use delete_redirect to delete.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'        => ['type' => 'integer'],
				'ids'       => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 500],
				'old_url'   => ['type' => 'string'],
				'new_url'   => ['type' => 'string'],
				'header'    => ['type' => 'integer', 'description' => '301 unless Advanced Mode is on in Redirects → Options.'],
				'comment'   => ['type' => 'string'],
				'published' => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => 'Needs Edit State.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$ids = [];

		if (isset($arguments['id'])) {
			$ids[] = (int) $arguments['id'];
		}

		foreach ((array) ($arguments['ids'] ?? []) as $id) {
			$ids[] = (int) $id;
		}

		$ids = array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > 0)));

		if ($ids === []) {
			return ToolResult::error('Nothing was saved. Pass id, or ids.');
		}

		if (count($ids) > 1 && array_key_exists('old_url', $arguments)) {
			return ToolResult::error('Nothing was saved. old_url must be unique, so it can only be changed one redirect at a time.');
		}

		$fields = array_intersect_key($arguments, array_flip(['old_url', 'new_url', 'header', 'comment', 'published']));

		if ($fields === []) {
			return ToolResult::error('Nothing was saved. Pass at least one of old_url, new_url, header, comment, published.');
		}

		if (array_diff(array_keys($fields), ['published']) !== []) {
			$this->requireCoreAction($actor, 'core.edit', 'com_redirect', 'change redirects');
		}

		if (array_key_exists('published', $fields)) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_redirect', 'enable, disable, archive or trash redirects');
		}

		$results = [];
		$changed = 0;

		foreach ($ids as $id) {
			try {
				$results[] = $this->updateOne($id, $fields);
				$changed++;
			} catch (\Throwable $e) {
				$results[] = ['id' => $id, 'ok' => false, 'error' => $this->exceptionTextForClient($e, $actor)];
			}
		}

		if (count($ids) === 1) {
			return empty($results[0]['ok'])
				? ToolResult::error('Nothing was saved. ' . $results[0]['error'])
				: ToolResult::json($results[0]);
		}

		return ToolResult::json(['changed' => $changed, 'refused' => count($ids) - $changed, 'results' => $results], $changed === 0);
	}

	private function updateOne(int $id, array $fields): array
	{
		$before = $this->redirectRow($id);

		if ($before === null) {
			throw new \InvalidArgumentException('No redirect with id ' . $id . '.');
		}

		$header = array_key_exists('header', $fields) ? (int) $fields['header'] : $before['header'];
		$newUrl = array_key_exists('new_url', $fields) ? trim((string) $fields['new_url']) : $before['new_url'];

		if (array_key_exists('header', $fields) || array_key_exists('new_url', $fields)) {
			$this->redirectCheckHeader($header, $newUrl);
		}

		if (array_key_exists('old_url', $fields)) {
			$this->redirectCheckSameAddress((string) $fields['old_url'], $id);
		}

		$data = ['id' => $id] + array_map(static fn ($v) => is_string($v) ? trim($v) : (int) $v, $fields);

		// The table checks old_url and new_url together, so it needs both.
		$data += ['old_url' => $before['old_url'], 'new_url' => $before['new_url'], 'header' => $before['header']];

		$model  = $this->getModel('com_redirect', 'Link');
		$result = $this->saveAdminModel($model, $data);

		if (!$result['ok']) {
			throw new \RuntimeException('com_redirect refused it: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		$after = $this->redirectRow($id);

		return ['id' => $id, 'ok' => true, 'changed' => array_keys($fields), 'redirect' => $after];
	}
}
