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
 * #11: enable or disable update sites through com_installer's Updatesites
 * model, as the list's toolbar does. Restricted: a disabled feed means no
 * update notices for that extension, security fixes included.
 */
final class SetUpdateSiteEnabledTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'set_update_site_enabled'; }

	public function getDescription(): string
	{
		return 'Enable or disable update sites (System → Update Sites). A disabled site gets no update notices, security '
			. 'fixes included, and a Joomla update or rebuild_update_sites can bring it back enabled, so this is a stopgap. '
			. 'Restricted: works only while a Super User has switched on "Change update sites" in MCP for J → Options → '
			. 'Restricted tools.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['update_site_ids', 'enabled'],
			'properties' => [
				'update_site_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 100],
				'enabled'         => ['type' => 'boolean'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function requiresPrivilege(): ?string { return 'update_sites'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.edit.state', 'com_installer', 'enable or disable update sites');

		$ids   = $this->usRequireIds($arguments);
		$value = $arguments['enabled'] ? 1 : 0;
		$model = $this->getModel('com_installer', 'Updatesites');

		$this->usMessages();
		$ok = (bool) $model->publish($ids, $value);

		if (!$ok) {
			return ToolResult::error('Not all were changed. com_installer: ' . (implode(' ', $this->usMessages()) ?: (string) $model->getError()));
		}

		return ToolResult::json([
			'ok'           => true,
			'enabled'      => (bool) $value,
			'update_sites' => array_values(array_map(static fn (array $s): array => array_intersect_key($s, array_flip(['update_site_id', 'name', 'enabled', 'extensions'])), $this->usRows($ids))),
		] + ($value === 0 ? ['note' => 'A Joomla update or a rebuild of the update sites can re-create these enabled. Check with list_update_sites after updating Joomla.'] : []));
	}
}
