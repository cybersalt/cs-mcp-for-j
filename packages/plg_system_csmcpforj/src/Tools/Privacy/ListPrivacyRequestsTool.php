<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Privacy;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class ListPrivacyRequestsTool extends AbstractTool
{
	use PrivacyTrait;

	public function getName(): string { return 'list_privacy_requests'; }

	public function getDescription(): string
	{
		return 'Users → Privacy → Requests: people asking for a copy of their data (export) or for it to be removed: '
			. 'email, type, status (pending = waiting for the person to confirm by email, confirmed = ready to act on, '
			. 'completed, invalid), date, and whether it is urgent (older than the Options\' notify days). Pass id for one.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'     => ['type' => 'integer'],
				'status' => ['type' => 'string', 'enum' => ['pending', 'confirmed', 'completed', 'invalid']],
				'type'   => ['type' => 'string', 'enum' => ['export', 'remove']],
				'search' => ['type' => 'string', 'description' => 'Text in the email.'],
				'limit'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_privacy', 'see privacy requests');

		if (isset($arguments['id'])) {
			$row = $this->prRequest((int) $arguments['id']);

			return $row === null ? ToolResult::error('No privacy request with id ' . (int) $arguments['id'] . '.') : ToolResult::json($row);
		}

		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['id', 'email', 'requested_at', 'status', 'request_type']))
			->from($db->quoteName('#__privacy_requests'))->order($db->quoteName('requested_at') . ' DESC');

		if (isset($arguments['status'])) {
			$status = (int) array_search($arguments['status'], self::$prStatus, true);
			$query->where($db->quoteName('status') . ' = :status')->bind(':status', $status, ParameterType::INTEGER);
		}

		if (isset($arguments['type'])) {
			$type = (string) $arguments['type'];
			$query->where($db->quoteName('request_type') . ' = :type')->bind(':type', $type);
		}

		if (isset($arguments['search'])) {
			$like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $arguments['search']) . '%';
			$query->where($db->quoteName('email') . ' LIKE :s')->bind(':s', $like);
		}

		$urgentDays = (int) ComponentHelper::getParams('com_privacy')->get('notify', 14);
		$urgentFrom = Factory::getDate('-' . $urgentDays . ' days')->toSql();
		$rows       = $db->setQuery($query, 0, max(1, min(500, (int) ($arguments['limit'] ?? 50))))->loadAssocList();

		foreach ($rows as &$row) {
			$row['status_name'] = self::$prStatus[(int) $row['status']] ?? (string) $row['status'];
			$row['urgent']      = in_array((int) $row['status'], [0, 1], true) && $row['requested_at'] < $urgentFrom;
		}

		return ToolResult::json(['count' => count($rows), 'urgent_after_days' => $urgentDays, 'requests' => $rows]);
	}
}
