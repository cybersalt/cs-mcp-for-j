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

final class ListLanguageOverridesTool extends AbstractTool
{
	use LanguageOverridesTrait;

	public function getName(): string { return 'list_language_overrides'; }

	public function getDescription(): string
	{
		return 'System → Language Overrides: the strings this site replaces in one language, for the site or the '
			. 'administrator (constant → your text). search_language_strings finds the constant for a text you want to change.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'language' => ['type' => 'string', 'description' => 'Default en-GB.'],
				'client'   => ['type' => 'string', 'enum' => ['site', 'administrator'], 'description' => 'Default site.'],
				'search'   => ['type' => 'string', 'description' => 'Text in the constant or the override.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_languages', 'see language overrides');

		$client   = $this->loClient($arguments);
		$language = $this->loLanguage($arguments, $client);
		$strings  = $this->loRead($client, $language);
		$search   = mb_strtolower(trim((string) ($arguments['search'] ?? '')));

		if ($search !== '') {
			$strings = array_filter($strings, static fn ($text, $key): bool => str_contains(mb_strtolower($key . ' ' . $text), $search), ARRAY_FILTER_USE_BOTH);
		}

		ksort($strings);

		return ToolResult::json(['language' => $language, 'client' => $client, 'count' => count($strings), 'overrides' => $strings]);
	}
}
