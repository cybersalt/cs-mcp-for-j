<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Extensions;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\RestrictedTools;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * The uninstall dry run on its own, outside the restricted tier, so an AI app
 * can show what removing something would mean before anyone switches
 * uninstalling on.
 */
final class CheckExtensionUninstallTool extends AbstractTool
{
	use UninstallTrait;

	public function getName(): string { return 'check_extension_uninstall'; }

	public function getDescription(): string
	{
		return 'What uninstalling extensions would do, without removing anything: each extension (by id or element) in the '
			. 'order it would be removed, its module instances (published, unpublished, trashed), menu items pointing at a '
			. 'component, articles containing its shortcode, its package, and anything that can\'t be removed (Joomla\'s own, '
			. 'MCP for J itself, a default template). Also says whether uninstalling is switched on on this site.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => $this->unSchemaTargets(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$actor->authorise('core.manage', 'com_installer')) {
			return ToolResult::error('Checking an uninstall needs access to Extensions → Manage, as in the Joomla admin.');
		}

		$rows = $this->unResolve($arguments);

		return ToolResult::json([
			'uninstall_switched_on' => RestrictedTools::switchedOn('uninstall'),
			'count'                 => count($rows),
			'extensions'            => array_map(fn (array $r): array => $this->unImpact($r), $rows),
			'not_found'             => array_values(array_diff(array_map('intval', (array) ($arguments['extension_ids'] ?? [])), array_map(static fn ($r): int => (int) $r['extension_id'], $rows))),
		]);
	}
}
