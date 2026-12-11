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
use Joomla\CMS\Access\Access;
use Joomla\CMS\User\User;

/**
 * Users → Access Levels: create (no id) or change one, through com_users'
 * Level model. As LevelModel::validate() rules, only a Super User may add or
 * remove a group that has Super User rights.
 */
final class SaveAccessLevelTool extends AbstractTool
{
	use UsersAclTrait;

	public function getName(): string { return 'save_access_level'; }

	public function getDescription(): string
	{
		return 'Create (no id) or change a viewing access level (Users → Access Levels): title, and group_ids (the user '
			. 'groups that may see content with this level; replaces the list). Only a Super User may add or remove a '
			. 'Super User group.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'        => ['type' => 'integer'],
				'title'     => ['type' => 'string', 'maxLength' => 100],
				'group_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'From list_user_groups.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id = (int) ($arguments['id'] ?? 0);
		$this->requireUsersRight($actor, $id > 0 ? 'core.edit' : 'core.create', $id > 0 ? 'changing access levels' : 'creating access levels');
		// LevelController::allowSave()
		$this->requireUsersRight($actor, 'core.admin', $id > 0 ? 'changing access levels' : 'creating access levels');

		$db  = $this->db;
		$row = $id > 0 ? $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id') . ' = ' . $id))->loadAssoc() : null;

		if ($id > 0 && !$row) {
			return ToolResult::error('Nothing was saved. No access level with id ' . $id . '.');
		}

		$title = trim((string) ($arguments['title'] ?? ($row['title'] ?? '')));

		if ($title === '') {
			return ToolResult::error('Nothing was saved. A new access level needs a title.');
		}

		$old    = array_map('intval', (array) json_decode((string) ($row['rules'] ?? '[]'), true));
		$groups = array_key_exists('group_ids', $arguments) ? array_values(array_unique(array_map('intval', (array) $arguments['group_ids']))) : $old;

		$known   = array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__usergroups')))->loadColumn());
		$unknown = array_diff($groups, $known);

		if ($unknown !== []) {
			return ToolResult::error('Nothing was saved. No user group with id ' . implode(', ', $unknown) . '.');
		}

		if (!$actor->authorise('core.admin')) {
			foreach (array_merge(array_diff($groups, $old), array_diff($old, $groups)) as $changed) {
				if (Access::checkGroup($changed, 'core.admin')) {
					return ToolResult::error('Nothing was saved. Only a Super User may add or remove a Super User group (group ' . $changed . ').');
				}
			}
		}

		$model  = $this->getModel('com_users', 'Level');
		$result = $this->saveAdminModel($model, ['id' => $id, 'title' => $title, 'rules' => $groups, 'ordering' => (int) ($row['ordering'] ?? 0)]);
		$saved  = $id > 0 ? $id : $result['id'];

		if (!$result['ok'] || $saved <= 0) {
			return ToolResult::error('Nothing was saved. com_users refused: ' . ($result['error'] ?: 'unknown reason'));
		}

		$out = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__viewlevels'))->where($db->quoteName('id') . ' = ' . $saved))->loadAssoc();

		return ToolResult::json(['ok' => true, 'access_level' => ['id' => (int) $out['id'], 'title' => $out['title'], 'group_ids' => json_decode((string) $out['rules'], true)]]);
	}
}
