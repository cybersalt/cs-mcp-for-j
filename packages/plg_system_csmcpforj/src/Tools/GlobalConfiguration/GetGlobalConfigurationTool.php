<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\GlobalConfiguration;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\RestrictedTools;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * #44: System → Global Configuration, read from configuration.php, grouped
 * by the screen's tabs. Passwords and the database connection show only
 * whether they are set. Super Users only, like the screen.
 */
final class GetGlobalConfigurationTool extends AbstractTool
{
	use GlobalConfigurationTrait;

	public function getName(): string { return 'get_global_configuration'; }

	public function getDescription(): string
	{
		return 'Read System → Global Configuration, grouped by its tabs (site, metadata, seo, cookie, system/server, cache, '
			. 'session, mail, locale, logging, proxy, webservices, database). Passwords and database details show only '
			. 'whether they are set. Marks the settings set_global_configuration may change. tab: just one tab.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['tab' => ['type' => 'string', 'description' => 'One fieldset, e.g. "mail", "seo", "site".']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (!$actor->authorise('core.admin')) {
			return ToolResult::error('Permission denied: Global Configuration is for Super Users, as in the Joomla admin.');
		}

		$tab    = trim((string) ($arguments['tab'] ?? ''));
		$config = $this->gcOnDisk();
		$fields = $this->gcFields();
		$tabs   = [];

		foreach ($fields as $key => $field) {
			if ($tab !== '' && $field['fieldset'] !== $tab) {
				continue;
			}

			if (in_array($field['fieldset'], ['permissions', 'filters'], true)) {
				continue;
			}

			$entry = ['label' => $field['label'], 'value' => $this->gcShow($key, $config[$key] ?? null, $field['type'])];
			$lock  = $this->gcLockReason($key, $field['fieldset']);

			if ($lock !== null) {
				$entry['read_only'] = true;
			}

			$tabs[$field['fieldset']][$key] = $entry;
		}

		if ($tab !== '' && $tabs === []) {
			return ToolResult::error('No tab "' . $tab . '". Tabs: ' . implode(', ', array_unique(array_column($fields, 'fieldset'))) . '.');
		}

		return ToolResult::json([
			'writes_switched_on' => RestrictedTools::switchedOn('global_config'),
			'tabs'               => $tabs,
		]);
	}
}
