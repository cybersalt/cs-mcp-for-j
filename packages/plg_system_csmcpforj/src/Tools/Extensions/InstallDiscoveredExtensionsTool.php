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
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\User\User;

/**
 * Extensions → Discover → Install: Joomla's Installer::discover_install() on
 * each row, as the Discover screen does. Runs the extension's install script
 * like install_extension, so it is for Super Users like install_extension.
 */
final class InstallDiscoveredExtensionsTool extends AbstractTool
{
	public function getName(): string { return 'install_discovered_extensions'; }

	public function getDescription(): string
	{
		return 'Install extensions found by discover_extensions (Extensions → Discover → Install), by extension_id. '
			. 'Runs each extension\'s own install script. Super Users only, like install_extension.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['extension_ids'],
			'properties' => ['extension_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function requiresPrivilege(): ?string { return 'install'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$actor->authorise('core.admin', 'com_installer')) {
			return ToolResult::error('Nothing was installed. Installing extensions is for Super Users, like install_extension.');
		}

		$ids  = array_values(array_unique(array_filter(array_map('intval', (array) $arguments['extension_ids']))));
		$db   = $this->db;
		$rows = $db->setQuery($db->getQuery(true)->select($db->quoteName(['extension_id', 'name', 'element', 'state']))->from($db->quoteName('#__extensions'))
			->where($db->quoteName('extension_id') . ' IN (' . implode(',', $ids ?: [0]) . ')'))->loadAssocList('extension_id');

		$notDiscovered = array_values(array_filter($ids, static fn (int $id): bool => !isset($rows[$id]) || (int) $rows[$id]['state'] !== -1));

		if ($notDiscovered !== []) {
			return ToolResult::error('Nothing was installed. Not a discovered extension: ' . implode(', ', $notDiscovered) . '. Run discover_extensions to list them.');
		}

		$app     = $this->app();
		$results = [];

		foreach ($ids as $id) {
			$app->getMessageQueue(true);
			// The shared instance, not new Installer(): install scripts ask
			// Installer::getInstance() for the paths (#73, tests/installer-guard).
			$installer = Installer::getInstance();

			try {
				$ok = (bool) $installer->discover_install($id);
			} catch (\Throwable $e) {
				$ok = false;
				$app->enqueueMessage($this->exceptionTextForClient($e, $actor), 'error');
			}

			$messages  = array_values(array_filter(array_map(static fn (array $m): string => trim(strip_tags((string) $m['message'])), $app->getMessageQueue(true))));
			$results[] = ['extension_id' => $id, 'name' => $rows[$id]['name'], 'element' => $rows[$id]['element'], 'ok' => $ok] + ($messages !== [] ? ['messages' => $messages] : []);
		}

		$allOk = !in_array(false, array_column($results, 'ok'), true);

		return ToolResult::json(['ok' => $allOk, 'results' => $results], !$allOk);
	}
}
