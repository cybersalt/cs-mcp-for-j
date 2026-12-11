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
 * Users → Access Levels → Delete, through com_users' Level model, which
 * keeps any level still used by an item (any table with an access column)
 * and says where.
 */
final class DeleteAccessLevelTool extends AbstractTool
{
	use UsersAclTrait;

	public function getName(): string { return 'delete_access_level'; }

	public function getDescription(): string
	{
		return 'Delete viewing access levels (Users → Access Levels). Joomla keeps a level that any article, module, menu '
			. 'item or other item still uses, and the answer says which tables use it.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['ids'],
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireUsersRight($actor, 'core.delete', 'deleting access levels');
		// LevelController::delete()
		$this->requireUsersRight($actor, 'core.admin', 'deleting access levels');

		$ids = array_values(array_unique(array_filter(array_map('intval', (array) $arguments['ids']))));
		$db  = $this->db;

		$this->app()->getMessageQueue(true);
		$this->app()->getLanguage()->load('com_users', JPATH_ADMINISTRATOR);

		$model = $this->getModel('com_users', 'Level');
		$pks   = $ids;
		$model->delete($pks);

		$left     = array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__viewlevels'))
			->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->loadColumn());
		$messages = array_values(array_filter(array_map(static fn (array $m): string => trim(strip_tags((string) $m['message'])), $this->app()->getMessageQueue(true))));

		if ((string) $model->getError() !== '') {
			$messages[] = strip_tags((string) $model->getError());
		}

		return ToolResult::json(['ok' => $left === [], 'deleted' => array_values(array_diff($ids, $left))]
			+ ($left !== [] ? ['kept' => $left] : []) + ($messages !== [] ? ['messages' => $messages] : []), $left !== []);
	}
}
