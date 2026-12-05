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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;
use Joomla\Registry\Registry;

/**
 * Whether redirects can work at all: the System - Redirect plugin does the
 * redirecting and collects 404s; the component only stores the rows. The
 * admin shows the same warning when the plugin is off.
 */
final class GetRedirectStatusTool extends AbstractTool
{
	use CoreAclTrait;
	use RedirectsTrait;

	public function getName(): string { return 'get_redirect_status'; }

	public function getDescription(): string
	{
		return 'Whether redirects work on this site: is the System - Redirect plugin enabled (without it nothing '
			. 'redirects), does it collect 404s, its excluded URLs, the Redirects Options (Advanced Mode, needed for '
			. 'codes other than 301) and how many redirects there are by status, plus unhandled 404s. Turn the plugin '
			. 'on with set_extension_enabled (its extension_id is in the answer).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_redirect', 'see the redirects');

		$db     = $this->db;
		$plugin = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['extension_id', 'enabled', 'params']))
				->from($db->quoteName('#__extensions'))
				->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
				->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
				->where($db->quoteName('element') . ' = ' . $db->quote('redirect'))
		)->loadAssoc();

		$params   = new Registry($plugin['params'] ?? '{}');
		$excludes = [];

		foreach ((array) $params->get('exclude_urls', []) as $exclude) {
			$exclude = (array) $exclude;

			if (trim((string) ($exclude['term'] ?? '')) !== '') {
				$excludes[] = ['term' => (string) $exclude['term'], 'regexp' => !empty($exclude['regexp'])];
			}
		}

		$counts = [];

		foreach (self::$redirectStates as $name => $state) {
			$counts[$name] = (int) $db->setQuery(
				$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__redirect_links'))
					->where($db->quoteName('published') . ' = ' . (int) $state)
			)->loadResult();
		}

		$unhandled = (int) $db->setQuery(
			$db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__redirect_links'))
				->where($db->quoteName('published') . ' != -2')
				->where('(' . $db->quoteName('new_url') . ' IS NULL OR ' . $db->quoteName('new_url') . ' = ' . $db->quote('') . ')')
		)->loadResult();

		$options = ComponentHelper::getParams('com_redirect');

		return ToolResult::json([
			'plugin' => $plugin === null ? ['installed' => false] : [
				'installed'      => true,
				'extension_id'   => (int) $plugin['extension_id'],
				'enabled'        => (bool) $plugin['enabled'],
				'collect_urls'   => (bool) $params->get('collect_urls', 1),
				'store_full_url' => (bool) $params->get('includeUrl', 1),
				'exclude_urls'   => $excludes,
			],
			'options' => [
				'advanced_mode'        => (bool) $options->get('mode', 0),
				'bulk_separator'       => (string) $options->get('separator', '|'),
				'bulk_import_enabled'  => (bool) $options->get('defaultImportState', 0),
			],
			'redirects'      => $counts,
			'unhandled_404s' => $unhandled,
			'note'           => $plugin !== null && !$plugin['enabled']
				? 'The System - Redirect plugin is disabled, so no redirect works and no 404s are collected.'
				: null,
		]);
	}
}
