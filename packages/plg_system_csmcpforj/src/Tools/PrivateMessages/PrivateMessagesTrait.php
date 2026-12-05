<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\PrivateMessages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Users → Private Messages (com_messages). Like the admin, every tool works on
 * the connected account's own inbox: a message can only be read or changed
 * by the user it was sent to.
 */
trait PrivateMessagesTrait
{
	use CoreAclTrait;

	private static array $pmStates = ['unread' => 0, 'read' => 1, 'trashed' => -2];

	private function pmRequireAccess(User $actor): void
	{
		$this->requireCoreAction($actor, 'core.manage', 'com_messages', 'use Private Messages');
	}

	/** Messages to $actor with these ids; others are reported, never touched. */
	private function pmOwnIds(User $actor, array $ids): array
	{
		$ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));

		if ($ids === []) {
			return [[], []];
		}

		$db  = $this->db;
		$uid = (int) $actor->id;
		$own = array_map('intval', $db->setQuery(
			$db->getQuery(true)->select($db->quoteName('message_id'))->from($db->quoteName('#__messages'))
				->whereIn($db->quoteName('message_id'), $ids)
				->where($db->quoteName('user_id_to') . ' = :uid')->bind(':uid', $uid, ParameterType::INTEGER)
		)->loadColumn());

		return [$own, array_values(array_diff($ids, $own))];
	}

	/** The connected user's Private Messages settings, with the form's defaults. */
	private function pmSettings(int $userId): array
	{
		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName(['cfg_name', 'cfg_value']))->from($db->quoteName('#__messages_cfg'))
				->where($db->quoteName('user_id') . ' = :uid')->bind(':uid', $userId, ParameterType::INTEGER)
		)->loadAssocList('cfg_name', 'cfg_value');

		return [
			'lock'        => (bool) (int) ($rows['lock'] ?? 0),
			'mail_on_new' => (bool) (int) ($rows['mail_on_new'] ?? 1),
			'auto_purge'  => (int) ($rows['auto_purge'] ?? 7),
		];
	}
}
