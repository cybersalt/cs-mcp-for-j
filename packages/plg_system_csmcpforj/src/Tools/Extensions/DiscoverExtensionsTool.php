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
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * Extensions → Discover: extensions whose files are on the server but which
 * Joomla doesn't know about (uploaded by FTP, or left by a failed install).
 * refresh: true runs Discover (com_installer's Discover model) first; the
 * list is the #__extensions rows with state -1, as the Discover screen shows.
 */
final class DiscoverExtensionsTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'discover_extensions'; }

	public function getDescription(): string
	{
		return 'List extensions whose files are on the server but that are not installed (Extensions → Discover). '
			. 'refresh: true scans the folders again first. Install them with install_discovered_extensions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['refresh' => ['type' => 'boolean', 'description' => 'Scan the folders again first (Discover button).']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'discover extensions');

		$found = null;

		if (!empty($arguments['refresh'])) {
			$found = (int) $this->getModel('com_installer', 'Discover')->discover();
			$this->app()->getMessageQueue(true);
		}

		$db   = $this->db;
		$rows = $db->setQuery($db->getQuery(true)
			->select($db->quoteName(['extension_id', 'name', 'type', 'element', 'folder', 'client_id', 'manifest_cache']))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('state') . ' = -1')
			->order($db->quoteName('name')))->loadAssocList();

		$list = array_map(static function (array $r): array {
			$manifest = json_decode((string) $r['manifest_cache'], true) ?: [];

			return [
				'extension_id' => (int) $r['extension_id'],
				'name'         => (string) $r['name'],
				'type'         => (string) $r['type'],
				'element'      => (string) $r['element'],
				'folder'       => (string) $r['folder'],
				'client'       => ['0' => 'site', '1' => 'administrator', '3' => 'api'][(string) $r['client_id']] ?? (string) $r['client_id'],
				'version'      => (string) ($manifest['version'] ?? ''),
				'author'       => (string) ($manifest['author'] ?? ''),
			];
		}, $rows);

		return ToolResult::json(($found !== null ? ['newly_found' => $found] : []) + ['count' => count($list), 'discovered' => $list]);
	}
}
