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
 * #11: delete update sites through com_installer's Updatesites model, which
 * also removes their links and cached updates and refuses Joomla's own.
 * Restricted, and only with confirm: true.
 */
final class DeleteUpdateSitesTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'delete_update_sites'; }

	public function getDescription(): string
	{
		return 'Delete update sites (System → Update Sites → Delete), with their cached updates. Joomla\'s own update sites '
			. 'are refused. The extension then gets no update notices until its update site is re-created (reinstall it, or '
			. 'Rebuild). Without confirm: true it only shows what would go. Restricted: works only while a Super User has '
			. 'switched on "Change update sites" in MCP for J → Options → Restricted tools.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['update_site_ids'],
			'properties' => [
				'update_site_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100],
				'confirm'         => ['type' => 'boolean', 'description' => 'true deletes them.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function requiresPrivilege(): ?string { return 'update_sites'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_installer', 'delete update sites');

		$ids   = $this->usRequireIds($arguments);
		$sites = $this->usRows($ids);
		$core  = array_values(array_filter($sites, static fn (array $s): bool => $s['joomla_core']));

		if ($core !== []) {
			return ToolResult::error('Nothing was deleted. ' . implode(', ', array_column($core, 'name')) . ' belong to Joomla itself and can\'t be deleted.');
		}

		if (($arguments['confirm'] ?? null) !== true) {
			return ToolResult::json(['dry_run' => true, 'note' => 'Nothing was deleted. Pass confirm: true to delete these.', 'update_sites' => array_values($sites)]);
		}

		$this->usMessages();
		$this->getModel('com_installer', 'Updatesites')->delete($ids);

		$messages = $this->usMessages();
		$left     = array_keys($this->usRows($ids));

		return ToolResult::json([
			'ok'      => $left === [],
			'deleted' => array_values(array_diff($ids, $left)),
		] + ($left !== [] ? ['not_deleted' => $left] : []) + ($messages !== [] ? ['messages' => $messages] : []), $left !== []);
	}
}
