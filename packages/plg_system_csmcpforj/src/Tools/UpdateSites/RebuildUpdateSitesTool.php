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
 * #11: System → Update Sites → Rebuild, through com_installer's model: every
 * non-core update site is deleted and re-created from the installed
 * extensions' manifests (download keys are kept by feed address).
 *
 * That is also what silently re-enables feeds someone switched off, so the
 * result lists the ones that were disabled before and are enabled now.
 * Restricted, and only with confirm: true.
 */
final class RebuildUpdateSitesTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'rebuild_update_sites'; }

	public function getDescription(): string
	{
		return 'Rebuild the update sites (System → Update Sites → Rebuild): Joomla deletes every non-core update site and '
			. 'creates them again from the installed extensions\' manifests. Fixes missing or duplicated sites; download keys '
			. 'are kept, but sites you disabled come back enabled (the result lists them). Needs confirm: true. Restricted: '
			. 'works only while a Super User has switched on "Change update sites" in MCP for J → Options → Restricted tools.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['confirm' => ['type' => 'boolean', 'description' => 'true rebuilds.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function requiresPrivilege(): ?string { return 'update_sites'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.admin', 'com_installer', 'rebuild update sites');

		$before   = $this->usRows();
		$disabled = array_filter($before, static fn (array $s): bool => !$s['enabled'] && !$s['joomla_core']);

		if (($arguments['confirm'] ?? null) !== true) {
			return ToolResult::json([
				'dry_run'           => true,
				'note'              => 'Nothing was changed. Pass confirm: true to rebuild.',
				'update_sites_now'  => count($before),
				'disabled_now'      => array_values(array_map(static fn (array $s): array => ['update_site_id' => $s['update_site_id'], 'name' => $s['name'], 'location' => $s['location']], $disabled)),
				'disabled_now_note' => 'These would most likely come back enabled.',
			]);
		}

		$this->usMessages();

		try {
			$this->getModel('com_installer', 'Updatesites')->rebuild();
		} catch (\Throwable $e) {
			return ToolResult::error('The rebuild failed: ' . $this->exceptionTextForClient($e, $actor));
		}

		$messages = $this->usMessages();
		$after    = $this->usRows();
		$nowOn    = [];

		foreach ($after as $site) {
			foreach ($disabled as $old) {
				if ($site['enabled'] && rtrim($site['location'], '/') === rtrim($old['location'], '/')) {
					$nowOn[] = ['update_site_id' => $site['update_site_id'], 'name' => $site['name'], 'location' => $site['location']];
				}
			}
		}

		return ToolResult::json([
			'ok'                  => true,
			'update_sites_before' => count($before),
			'update_sites_after'  => count($after),
			're_enabled'          => $nowOn,
		] + ($nowOn !== [] ? ['note' => 'These were disabled before the rebuild and are enabled again. Disable them again with set_update_site_enabled if they should stay off.'] : [])
			+ ($messages !== [] ? ['messages' => $messages] : []));
	}
}
