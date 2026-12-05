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
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\User\User;

/**
 * System → Languages → Default, through com_languages' Installed model
 * (it stores the choice in com_languages' params).
 */
final class SetDefaultLanguageTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'set_default_language'; }

	public function getDescription(): string
	{
		return 'Make an installed language the default for the site or the administrator (System → Languages → Default). '
			. 'The language must be installed for that client (list_languages).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['client', 'language'],
			'properties' => [
				'client'   => ['type' => 'string', 'enum' => ['site', 'administrator']],
				'language' => ['type' => 'string', 'description' => 'e.g. "fr-FR".'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.edit.state', 'com_languages', 'change the default language');

		$client   = (string) $arguments['client'];
		$language = (string) $arguments['language'];

		if (!isset(LanguageHelper::getKnownLanguages(\constant('JPATH_' . strtoupper($client)))[$language])) {
			return ToolResult::error('Nothing was changed. ' . $language . ' is not installed for the ' . $client . '.');
		}

		$model = $this->getModel('com_languages', 'Installed');
		$model->setState('client_id', $client === 'site' ? 0 : 1);

		if (!$model->publish($language)) {
			return ToolResult::error('Nothing was changed. com_languages refused: ' . strip_tags((string) $model->getError()));
		}

		// Read back from the database: ComponentHelper keeps the params it loaded earlier.
		$db     = $this->db;
		$params = json_decode((string) $db->setQuery($db->getQuery(true)->select($db->quoteName('params'))->from($db->quoteName('#__extensions'))
			->where($db->quoteName('element') . ' = ' . $db->quote('com_languages'))
			->where($db->quoteName('type') . ' = ' . $db->quote('component')))->loadResult(), true) ?: [];

		return ToolResult::json(['ok' => ($params[$client] ?? null) === $language, 'client' => $client, 'default' => $params[$client] ?? null]);
	}
}
