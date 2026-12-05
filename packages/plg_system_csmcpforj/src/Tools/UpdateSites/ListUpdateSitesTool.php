<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\UpdateSites;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * System → Update Sites (#11), with each site's extensions, so a feed still
 * checked for a disabled or removed extension shows up.
 */
final class ListUpdateSitesTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'list_update_sites'; }

	public function getDescription(): string
	{
		return 'List the update sites (System → Update Sites): name, feed location, enabled, last checked, pending updates, '
			. 'whether a download key is set (never the key), and the extensions each one serves with their own enabled state. '
			. 'A "warning" marks a feed Joomla still checks although its extension is disabled or gone. only_problems: true '
			. 'returns just those.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search'        => ['type' => 'string', 'description' => 'Part of the name or feed address.'],
				'enabled'       => ['type' => 'boolean'],
				'only_problems' => ['type' => 'boolean'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'see update sites');

		$sites = array_values($this->usRows([], trim((string) ($arguments['search'] ?? '')), isset($arguments['enabled']) ? (bool) $arguments['enabled'] : null));

		if (!empty($arguments['only_problems'])) {
			$sites = array_values(array_filter($sites, static fn (array $s): bool => isset($s['warning'])));
		}

		return ToolResult::json([
			'count'        => count($sites),
			'with_warning' => count(array_filter($sites, static fn (array $s): bool => isset($s['warning']))),
			'update_sites' => $sites,
		]);
	}
}
