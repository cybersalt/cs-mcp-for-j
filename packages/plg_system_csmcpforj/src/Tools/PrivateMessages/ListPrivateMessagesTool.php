<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\PrivateMessages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class ListPrivateMessagesTool extends AbstractTool
{
	use PrivateMessagesTrait;

	public function getName(): string { return 'list_private_messages'; }

	public function getDescription(): string
	{
		return 'The connected account\'s inbox in Users → Private Messages (messages between administrators, and the '
			. 'notices Joomla sends Super Users): sender, subject, date, read or unread. Default: unread and read, newest '
			. 'first. get_private_message reads one.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'status'       => ['type' => 'string', 'enum' => ['unread', 'read', 'trashed', 'all']],
				'search'       => ['type' => 'string', 'description' => 'Text in the subject or message.'],
				'from_user_id' => ['type' => 'integer'],
				'limit'        => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 50.'],
				'offset'       => ['type' => 'integer', 'minimum' => 0],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->pmRequireAccess($actor);

		$db    = $this->db;
		$uid   = (int) $actor->id;
		$query = $db->getQuery(true)
			->from($db->quoteName('#__messages', 'm'))
			->join('LEFT', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('m.user_id_from'))
			->where($db->quoteName('m.user_id_to') . ' = :uid')->bind(':uid', $uid, ParameterType::INTEGER);

		$status = (string) ($arguments['status'] ?? '');

		if (isset(self::$pmStates[$status])) {
			$query->where($db->quoteName('m.state') . ' = ' . self::$pmStates[$status]);
		} elseif ($status !== 'all') {
			$query->whereIn($db->quoteName('m.state'), [0, 1]);
		}

		if (isset($arguments['search'])) {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $arguments['search']) . '%';
			$query->where('(' . $db->quoteName('m.subject') . ' LIKE :s1 OR ' . $db->quoteName('m.message') . ' LIKE :s2)')
				->bind(':s1', $like)->bind(':s2', $like);
		}

		if (isset($arguments['from_user_id'])) {
			$from = (int) $arguments['from_user_id'];
			$query->where($db->quoteName('m.user_id_from') . ' = :from')->bind(':from', $from, ParameterType::INTEGER);
		}

		$total  = (int) $db->setQuery((clone $query)->select('COUNT(*)'))->loadResult();
		$limit  = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
		$offset = max(0, (int) ($arguments['offset'] ?? 0));

		$rows = $db->setQuery(
			$query->select([$db->quoteName('m.message_id', 'id'), $db->quoteName('m.user_id_from', 'from_user_id'), $db->quoteName('u.name', 'from_name'),
				$db->quoteName('m.subject'), $db->quoteName('m.date_time'), $db->quoteName('m.state'), $db->quoteName('m.priority')])
				->order($db->quoteName('m.date_time') . ' DESC'),
			$offset,
			$limit
		)->loadAssocList();

		foreach ($rows as &$row) {
			$row['status'] = (string) (array_search((int) $row['state'], self::$pmStates, true) ?: $row['state']);
		}

		return ToolResult::json(['total' => $total, 'count' => count($rows), 'messages' => $rows]);
	}
}
