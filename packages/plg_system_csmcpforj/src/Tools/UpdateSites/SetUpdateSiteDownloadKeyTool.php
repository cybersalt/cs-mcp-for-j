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
 * #11: set or clear an update site's download key, the one field Joomla's
 * Update Site edit form allows, through com_installer's Updatesite model
 * (it wraps the key in the extension's own prefix/suffix and clears the
 * site's cached updates so they are fetched again with the key).
 */
final class SetUpdateSiteDownloadKeyTool extends AbstractTool
{
	use CoreAclTrait;
	use UpdateSitesTrait;

	public function getName(): string { return 'set_update_site_download_key'; }

	public function getDescription(): string
	{
		return 'Set or clear the download key of a paid extension\'s update site (System → Update Sites → edit), so its '
			. 'updates can be installed. Pass the key exactly as the vendor gives it ("" clears it). Only for extensions that '
			. 'declare download-key support. The key is never shown back.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['update_site_id', 'download_key'],
			'properties' => [
				'update_site_id' => ['type' => 'integer'],
				'download_key'   => ['type' => 'string', 'maxLength' => 500],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.edit', 'com_installer', 'edit update sites');

		$id  = $this->usRequireIds(['update_site_ids' => [(int) $arguments['update_site_id']]])[0];
		$key = trim((string) $arguments['download_key']);

		if (preg_match('/[\s&#]/', $key)) {
			return ToolResult::error('Nothing was saved. A download key has no spaces, & or #; pass only the key itself.');
		}

		$model = $this->getModel('com_installer', 'Updatesite');

		try {
			// Throws when the site has no extension left to read the prefix from.
			$item = $model->getItem($id);
		} catch (\TypeError) {
			$item = null;
		}

		if (empty($item->update_site_id) || ($item->downloadIdPrefix ?? '') === '') {
			return ToolResult::error('Nothing was saved. This update site\'s extension does not declare download-key support, so Joomla has no field for a key.');
		}

		$result = $this->saveAdminModel($model, [
			'update_site_id'   => $id,
			'extra_query'      => $key,
			'downloadIdPrefix' => $key === '' ? '' : (string) $item->downloadIdPrefix,
			'downloadIdSuffix' => $key === '' ? '' : (string) $item->downloadIdSuffix,
		]);

		if (!$result['ok']) {
			return ToolResult::error('Nothing was saved. com_installer refused: ' . ($result['error'] ?: 'unknown reason'));
		}

		$site = $this->usRows([$id])[$id];

		return ToolResult::json(['ok' => true, 'update_site_id' => $id, 'name' => $site['name'], 'download_key_set' => $site['download_key_set'],
			'note' => 'Its cached updates were cleared; run find_extension_updates to fetch them again.']);
	}
}
