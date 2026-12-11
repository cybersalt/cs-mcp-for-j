<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Privacy;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\Database\ParameterType;

/**
 * Users → Privacy (com_privacy): information requests (export or remove a
 * person's data) and consents. The work is done by com_privacy's own models
 * and the Privacy plugins, which also write the action log entries and the
 * emails, as in the admin.
 */
trait PrivacyTrait
{
	use CoreAclTrait;

	private static array $prStatus = [0 => 'pending', 1 => 'confirmed', 2 => 'completed', -1 => 'invalid'];

	/**
	 * com_privacy's Dispatcher lets nobody into Privacy without Configure ACL &
	 * Options on it, so Manage / Edit / Delete alone (Editors and Managers by
	 * default) are not enough to see or export someone's data.
	 */
	private function requirePrivacyScreen(\Joomla\CMS\User\User $actor, string $what): void
	{
		$this->requireCoreAction($actor, 'core.admin', 'com_privacy', $what);
	}

	private function prRequest(int $id): ?array
	{
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)
			->select($db->quoteName(['id', 'email', 'requested_at', 'status', 'request_type', 'confirm_token_created_at']))
			->from($db->quoteName('#__privacy_requests'))
			->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadAssoc();

		if (!is_array($row)) {
			return null;
		}

		$row['status_name'] = self::$prStatus[(int) $row['status']] ?? (string) $row['status'];

		return $row;
	}
}
