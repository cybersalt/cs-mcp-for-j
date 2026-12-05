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
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\User\User;

/**
 * The override form's "Search text you want to change": finds which constant
 * holds a text, in the language files of the site or the administrator (core,
 * and every component, module, plugin and template folder), without the
 * #__overrider cache the admin screen builds.
 */
final class SearchLanguageStringsTool extends AbstractTool
{
	use LanguageOverridesTrait;

	public function getName(): string { return 'search_language_strings'; }

	public function getDescription(): string
	{
		return 'Find the language constant behind a text on the site, to override it with set_language_override: search the '
			. 'texts ("value", default) or the constant names, in one language for the site or the administrator. Returns '
			. 'constant, current text and the file it comes from.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['search'],
			'properties' => [
				'search'    => ['type' => 'string'],
				'search_in' => ['type' => 'string', 'enum' => ['value', 'constant']],
				'language'  => ['type' => 'string', 'description' => 'Default en-GB.'],
				'client'    => ['type' => 'string', 'enum' => ['site', 'administrator'], 'description' => 'Default site.'],
				'limit'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'description' => 'Default 50.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_languages', 'search language strings');

		$client   = $this->loClient($arguments);
		$language = $this->loLanguage($arguments, $client);
		$search   = mb_strtolower($this->requireString($arguments, 'search'));
		$inKeys   = ($arguments['search_in'] ?? 'value') === 'constant';
		$limit    = max(1, min(200, (int) ($arguments['limit'] ?? 50)));
		$base     = \constant('JPATH_' . strtoupper($client));
		$files    = glob($base . '/language/' . $language . '/*.ini') ?: [];

		foreach (['components', 'modules', 'templates'] as $folder) {
			$files = array_merge($files, glob($base . '/' . $folder . '/*/language/' . $language . '/*.ini') ?: []);
		}

		$files   = array_merge($files, glob(JPATH_PLUGINS . '/*/*/language/' . $language . '/*.ini') ?: []);
		$results = [];

		foreach (array_unique($files) as $file) {
			foreach ((array) LanguageHelper::parseIniFile($file) as $constant => $text) {
				if (str_contains(mb_strtolower($inKeys ? (string) $constant : (string) $text), $search)) {
					$results[$constant] ??= ['constant' => $constant, 'text' => (string) $text, 'file' => substr($file, strlen(JPATH_ROOT) + 1)];

					if (count($results) >= $limit) {
						break 2;
					}
				}
			}
		}

		$overridden = $this->loRead($client, $language);

		foreach ($results as $constant => &$row) {
			if (isset($overridden[$constant])) {
				$row['overridden_as'] = $overridden[$constant];
			}
		}

		return ToolResult::json(['language' => $language, 'client' => $client, 'count' => count($results), 'strings' => array_values($results)]);
	}
}
