<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * The Multi-factor Authentication tab of a user: which methods they have set
 * up (#__user_mfa), never the secrets those rows hold.
 */
final class ListUserMfaMethodsTool extends AbstractTool
{
	use UsersAclTrait;

	public function getName(): string { return 'list_user_mfa_methods'; }

	public function getDescription(): string
	{
		return 'The Multi-factor Authentication methods a user has set up (authenticator app, passkey, YubiKey, backup '
			. 'codes, ...): title, method, default, created and last used. Never the secrets. Without user_ids: every user '
			. 'with MFA. Pass user_ids to check particular users (an empty list means no MFA).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['user_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 100]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) ($arguments['user_ids'] ?? [])))));

		if ($ids !== [$actor->id]) {
			$this->requireUsersRight($actor, 'core.manage', 'seeing other users\' MFA');
		}

		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['m.id', 'm.user_id', 'm.title', 'm.method', 'm.default', 'm.created_on', 'm.last_used', 'u.username', 'u.name']))
			->from($db->quoteName('#__user_mfa', 'm'))
			->join('INNER', $db->quoteName('#__users', 'u'), $db->quoteName('u.id') . ' = ' . $db->quoteName('m.user_id'))
			->order([$db->quoteName('m.user_id'), $db->quoteName('m.id')]);

		if ($ids !== []) {
			$query->where($db->quoteName('m.user_id') . ' IN (' . implode(',', $ids) . ')');
		}

		$users = [];

		foreach ($db->setQuery($query, 0, 2000)->loadAssocList() as $row) {
			$uid = (int) $row['user_id'];
			$users[$uid] ??= ['user_id' => $uid, 'username' => $row['username'], 'name' => $row['name'], 'methods' => []];
			$users[$uid]['methods'][] = [
				'id'         => (int) $row['id'],
				'method'     => (string) $row['method'],
				'title'      => (string) $row['title'],
				'default'    => (bool) $row['default'],
				'created_on' => $row['created_on'],
				'last_used'  => $row['last_used'],
			];
		}

		foreach ($ids as $id) {
			$users[$id] ??= ['user_id' => $id, 'methods' => []];
		}

		return ToolResult::json(['count' => count(array_filter($users, static fn (array $u): bool => $u['methods'] !== [])), 'users' => array_values($users)]);
	}
}
