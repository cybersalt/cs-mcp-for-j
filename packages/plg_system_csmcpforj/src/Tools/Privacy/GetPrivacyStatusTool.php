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

/** The Privacy dashboard and Extension Capabilities screen, as data. */
final class GetPrivacyStatusTool extends AbstractTool
{
	use PrivacyTrait;

	public function getName(): string { return 'get_privacy_status'; }

	public function getDescription(): string
	{
		return 'Privacy at a glance (Users → Privacy → Dashboard): requests by status and type, how many are urgent, '
			. 'consents by status, and what each extension says it does with personal data (Extension Capabilities).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_privacy', 'see privacy');

		$db       = $this->db;
		$requests = [];

		foreach ($db->setQuery($db->getQuery(true)->select([$db->quoteName('status'), $db->quoteName('request_type'), 'COUNT(*) AS ' . $db->quoteName('n')])
			->from($db->quoteName('#__privacy_requests'))->group([$db->quoteName('status'), $db->quoteName('request_type')]))->loadAssocList() as $row) {
			$requests[self::$prStatus[(int) $row['status']] ?? $row['status']][$row['request_type']] = (int) $row['n'];
		}

		$consents = $db->setQuery($db->getQuery(true)->select([$db->quoteName('state'), 'COUNT(*) AS ' . $db->quoteName('n')])
			->from($db->quoteName('#__privacy_consents'))->group($db->quoteName('state')))->loadAssocList('state', 'n');

		$capabilities = [];
		\Joomla\CMS\Factory::getApplication()->getLanguage()->load('com_privacy', JPATH_ADMINISTRATOR);

		foreach ((array) $this->getModel('com_privacy', 'Capabilities')->getCapabilities() as $extension => $items) {
			$capabilities[strip_tags(\Joomla\CMS\Language\Text::_((string) $extension))] = array_map(static fn ($t): string => trim(strip_tags((string) $t)), (array) $items);
		}

		return ToolResult::json([
			'requests'        => $requests,
			'urgent_requests' => (int) $this->getModel('com_privacy', 'Requests')->getNumberUrgentRequests(),
			'consents'        => ['valid' => (int) ($consents[1] ?? 0), 'obsolete' => (int) ($consents[0] ?? 0), 'invalidated' => (int) ($consents[-1] ?? 0)],
			'capabilities'    => $capabilities,
		]);
	}
}
