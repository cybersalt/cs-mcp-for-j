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
use Joomla\Database\ParameterType;

final class ListRedirectsTool extends AbstractTool
{
	use CoreAclTrait;
	use RedirectsTrait;

	private const SORTS = ['id' => 'id', 'old_url' => 'old_url', 'hits' => 'hits', 'created' => 'created_date', 'modified' => 'modified_date'];

	public function getName(): string { return 'list_redirects'; }

	public function getDescription(): string
	{
		return 'List the redirects in Components → Redirects (com_redirect): old URL → new URL, status code, hits, '
			. 'status, comment, referer and dates. The System - Redirect plugin also records 404s here as unpublished '
			. 'rows with no new URL: only_unhandled lists those, most-hit first is sort "hits". Default: every status '
			. 'except trashed, newest first.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'status'         => ['type' => 'string', 'enum' => ['published', 'unpublished', 'archived', 'trashed', 'all'],
					'description' => 'Default: all but trashed.'],
				'search'         => ['type' => 'string', 'description' => 'Text in the old URL, new URL or comment. "id:12" finds one id.'],
				'only_unhandled' => ['type' => 'boolean', 'description' => 'Only rows with no new URL (404s the plugin collected).'],
				'sort'           => ['type' => 'string', 'enum' => array_keys(self::SORTS), 'description' => 'Default: id.'],
				'direction'      => ['type' => 'string', 'enum' => ['asc', 'desc'], 'description' => 'Default: desc.'],
				'limit'          => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
				'offset'         => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_redirect', 'see the redirects');

		$db    = $this->db;
		$query = $db->getQuery(true)->from($db->quoteName('#__redirect_links'));

		$status = (string) ($arguments['status'] ?? '');

		if ($status === 'all') {
			// no filter
		} elseif (isset(self::$redirectStates[$status])) {
			$state = self::$redirectStates[$status];
			$query->where($db->quoteName('published') . ' = :state')->bind(':state', $state, ParameterType::INTEGER);
		} else {
			$query->where($db->quoteName('published') . ' != -2');
		}

		$search = trim((string) ($arguments['search'] ?? ''));

		if (preg_match('/^id:(\d+)$/i', $search, $m)) {
			$id = (int) $m[1];
			$query->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER);
		} elseif ($search !== '') {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
			$query->where('(' . $db->quoteName('old_url') . ' LIKE :s1 OR ' . $db->quoteName('new_url') . ' LIKE :s2 OR '
				. $db->quoteName('comment') . ' LIKE :s3)')
				->bind(':s1', $like)->bind(':s2', $like)->bind(':s3', $like);
		}

		if (!empty($arguments['only_unhandled'])) {
			$query->where('(' . $db->quoteName('new_url') . ' IS NULL OR ' . $db->quoteName('new_url') . ' = ' . $db->quote('') . ')');
		}

		$total = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();

		$sort      = self::SORTS[(string) ($arguments['sort'] ?? 'id')] ?? 'id';
		$direction = strtolower((string) ($arguments['direction'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
		$limit     = max(1, min(500, (int) ($arguments['limit'] ?? 50)));
		$offset    = max(0, (int) ($arguments['offset'] ?? 0));

		$rows = $db->setQuery(
			$query->select('*')->order($db->quoteName($sort) . ' ' . $direction . ', ' . $db->quoteName('id') . ' DESC'),
			$offset,
			$limit
		)->loadAssocList();

		return ToolResult::json([
			'total'         => $total,
			'count'         => count($rows),
			'limit'         => $limit,
			'offset'        => $offset,
			'advanced_mode' => $this->redirectAdvancedMode(),
			'redirects'     => array_map(fn (array $row): array => $this->redirectOut($row), $rows),
		]);
	}
}
