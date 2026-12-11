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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Updater\Updater;
use Joomla\CMS\User\User;

/**
 * Extensions → Update → Check for Updates: fetch the enabled feeds now
 * (check_for_updates only reads what was fetched last time), with the
 * minimum stability set in com_installer's Options.
 */
final class FindExtensionUpdatesTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'find_extension_updates'; }

	public function getDescription(): string
	{
		return 'Fetch the update feeds now and list the extensions with an update (Extensions → Update → Check for Updates). '
			. 'check_for_updates only reads the last fetch. If it fails, a broken feed is the usual cause: run '
			. 'check_update_site_health.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['extension_id' => ['type' => 'integer', 'description' => 'Only this extension\'s feeds (default: all).']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'check for updates');

		$eid       = (int) ($arguments['extension_id'] ?? 0);
		$stability = (int) ComponentHelper::getParams('com_installer')->get('minimum_stability', Updater::STABILITY_STABLE);

		$this->app()->getMessageQueue(true);

		try {
			Updater::getInstance()->findUpdates($eid, 0, $stability);
		} catch (\Throwable $e) {
			return ToolResult::error('Checking for updates failed: ' . $this->exceptionTextForClient($e, $actor)
				. ' A broken update feed is the usual cause; run check_update_site_health to find it.');
		}

		$db    = $this->db;
		$query = $db->getQuery(true)
			->select($db->quoteName(['u.update_id', 'u.update_site_id', 'u.extension_id', 'u.name', 'u.element', 'u.type', 'u.folder', 'u.client_id', 'u.version', 'u.infourl']))
			->select($db->quoteName('e.manifest_cache'))
			->from($db->quoteName('#__updates', 'u'))
			->join('LEFT', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('u.extension_id'))
			->where($db->quoteName('u.extension_id') . ' != 0')
			->order($db->quoteName('u.name'));

		if ($eid > 0) {
			$query->where($db->quoteName('u.extension_id') . ' = ' . $eid);
		}

		$rows = array_map(static function (array $r): array {
			$r['installed_version'] = (string) (json_decode((string) $r['manifest_cache'], true)['version'] ?? '');
			unset($r['manifest_cache']);

			return $r;
		}, $db->setQuery($query)->loadAssocList());

		// Joomla's "could not open the update site" message carries the raw
		// feed address, download key included.
		$messages = array_values(array_filter(array_map(fn (array $m): string => $this->usMaskLocation(trim(strip_tags((string) $m['message']))), $this->app()->getMessageQueue(true))));

		return ToolResult::json(['count' => count($rows), 'updates' => $rows] + ($messages !== [] ? ['messages' => $messages] : []));
	}
}
