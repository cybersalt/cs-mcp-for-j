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
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class ListPrivacyConsentsTool extends AbstractTool
{
	use PrivacyTrait;

	private const STATES = ['valid' => 1, 'obsolete' => 0, 'invalidated' => -1];

	public function getName(): string { return 'list_privacy_consents'; }

	public function getDescription(): string
	{
		return 'Users → Privacy → Consents: who agreed to what and when (the privacy policy, terms), and whether the '
			. 'consent is still valid, obsolete or invalidated. Filter by user, subject or status.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'user_id' => ['type' => 'integer'],
				'subject' => ['type' => 'string', 'description' => 'e.g. "PLG_SYSTEM_PRIVACYCONSENT_SUBJECT".'],
				'status'  => ['type' => 'string', 'enum' => array_keys(self::STATES)],
				'limit'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'description' => 'Default 50.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_privacy', 'see privacy consents');

		$db    = $this->db;
		$query = $db->getQuery(true)
			->select([$db->quoteName('c.id'), $db->quoteName('c.user_id'), $db->quoteName('u.username'), $db->quoteName('u.name'),
				$db->quoteName('c.subject'), $db->quoteName('c.state'), $db->quoteName('c.created')])
			->from($db->quoteName('#__privacy_consents', 'c'))
			->join('LEFT', $db->quoteName('#__users', 'u') . ' ON ' . $db->quoteName('u.id') . ' = ' . $db->quoteName('c.user_id'))
			->order($db->quoteName('c.created') . ' DESC');

		$bound = [];

		if (isset($arguments['user_id'])) {
			$bound['uid'] = (int) $arguments['user_id'];
			$query->where($db->quoteName('c.user_id') . ' = :uid')->bind(':uid', $bound['uid'], ParameterType::INTEGER);
		}

		if (isset($arguments['subject'])) {
			$bound['subject'] = (string) $arguments['subject'];
			$query->where($db->quoteName('c.subject') . ' = :subject')->bind(':subject', $bound['subject']);
		}

		if (isset($arguments['status'])) {
			$bound['state'] = self::STATES[(string) $arguments['status']];
			$query->where($db->quoteName('c.state') . ' = :state')->bind(':state', $bound['state'], ParameterType::INTEGER);
		}

		$rows = $db->setQuery($query, 0, max(1, min(500, (int) ($arguments['limit'] ?? 50))))->loadAssocList();

		foreach ($rows as &$row) {
			$row['status'] = (string) (array_search((int) $row['state'], self::STATES, true) ?: $row['state']);
		}

		return ToolResult::json(['count' => count($rows), 'consents' => $rows]);
	}
}
