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

final class ListLanguagePacksTool extends AbstractTool
{
	use LanguagePacksTrait;

	public function getName(): string { return 'list_language_packs'; }

	public function getDescription(): string
	{
		return 'The language packs Joomla can install for this version (System → Install → Languages), from Joomla\'s '
			. 'language update site: element (e.g. "pkg_fr-FR"), name, version, and whether it is installed. '
			. 'install_language_pack installs one.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => ['search' => ['type' => 'string']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_installer', 'see language packs');

		$installed = LanguageHelper::getKnownLanguages(JPATH_SITE);
		$search    = mb_strtolower(trim((string) ($arguments['search'] ?? '')));
		$out       = [];

		foreach ($this->lpAvailable() as $pack) {
			if ($search !== '' && !str_contains(mb_strtolower($pack['name'] . ' ' . $pack['element']), $search)) {
				continue;
			}

			$tag   = (string) preg_replace('/^pkg_/', '', $pack['element']);
			$out[] = ['element' => $pack['element'], 'name' => $pack['name'], 'version' => $pack['version'], 'installed' => isset($installed[$tag])];
		}

		return ToolResult::json(['count' => count($out), 'packs' => $out]);
	}
}
