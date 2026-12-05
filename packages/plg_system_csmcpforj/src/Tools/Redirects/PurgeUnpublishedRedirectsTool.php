<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Redirects;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * The admin's "Purge Unpublished" button (LinksModel::purge()): deletes every
 * disabled redirect, which is mostly the 404s the plugin collected. The admin
 * only asks for the screen; here it needs Delete, since nothing can bring the
 * rows back.
 */
final class PurgeUnpublishedRedirectsTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'purge_unpublished_redirects'; }

	public function getDescription(): string
	{
		return 'Delete every DISABLED redirect for good, like Components → Redirects → Purge Unpublished: mostly the '
			. '404s the System - Redirect plugin collected, but also any redirect someone switched off. Cannot be undone. '
			. 'Pass confirm: true. Check first with list_redirects {"status": "unpublished"}.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['confirm'],
			'properties'           => ['confirm' => ['type' => 'boolean', 'description' => 'Must be true.']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (($arguments['confirm'] ?? null) !== true) {
			return ToolResult::error('Nothing was deleted. Pass confirm: true to delete every disabled redirect.');
		}

		$this->requireCoreAction($actor, 'core.delete', 'com_redirect', 'purge redirects');

		$db    = $this->db;
		$count = (int) $db->setQuery(
			$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__redirect_links'))->where($db->quoteName('published') . ' = 0')
		)->loadResult();

		$model = $this->getModel('com_redirect', 'Links');

		if (!$model->purge()) {
			return ToolResult::error('com_redirect could not purge the disabled redirects.');
		}

		return ToolResult::json(['ok' => true, 'deleted' => $count]);
	}
}
