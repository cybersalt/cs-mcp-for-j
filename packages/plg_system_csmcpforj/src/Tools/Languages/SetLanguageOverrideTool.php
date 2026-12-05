<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Languages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class SetLanguageOverrideTool extends AbstractTool
{
	use LanguageOverridesTrait;

	public function getName(): string { return 'set_language_override'; }

	public function getDescription(): string
	{
		return 'Add or change language overrides: replace one of Joomla\'s (or an extension\'s) texts with your own, e.g. '
			. '{"COM_CONTENT_READ_MORE": "Continue reading"}. Pass "overrides" (constant → text) for one language and client; '
			. 'both_clients: true writes them for the site and the administrator. Constants are made upper case, as Joomla does.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['overrides'],
			'properties' => [
				'language'     => ['type' => 'string', 'description' => 'Default en-GB.'],
				'client'       => ['type' => 'string', 'enum' => ['site', 'administrator'], 'description' => 'Default site.'],
				'overrides'    => ['type' => 'object', 'description' => 'Constant → text. Up to 500.', 'additionalProperties' => ['type' => 'string']],
				'both_clients' => ['type' => 'boolean'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.create', 'com_languages', 'add language overrides');

		$overrides = [];

		foreach ((array) $arguments['overrides'] as $constant => $text) {
			$constant = strtoupper(trim((string) $constant));

			if (!preg_match('/^[A-Z0-9_.\-]+$/', $constant)) {
				return ToolResult::error('Nothing was saved. "' . $constant . '" is not a valid constant (letters, digits, _ . -).');
			}

			if (in_array($constant, self::$loReserved, true)) {
				return ToolResult::error('Nothing was saved. ' . $constant . ' is a reserved word Joomla doesn\'t allow as a constant.');
			}

			if (!is_scalar($text)) {
				return ToolResult::error('Nothing was saved. The text for ' . $constant . ' must be a string.');
			}

			$overrides[$constant] = (string) $text;
		}

		if ($overrides === [] || count($overrides) > 500) {
			return ToolResult::error('Nothing was saved. Pass 1 to 500 overrides.');
		}

		$client  = $this->loClient($arguments);
		$clients = !empty($arguments['both_clients']) ? ['site', 'administrator'] : [$client];
		$done    = [];

		foreach ($clients as $c) {
			$language = $this->loLanguage($arguments, $c);
			// New ones first, as OverrideModel prepends them.
			$this->loWrite($c, $language, $overrides + $this->loRead($c, $language));
			$done[] = $c;
		}

		return ToolResult::json(['ok' => true, 'clients' => $done, 'saved' => array_keys($overrides)]);
	}
}
