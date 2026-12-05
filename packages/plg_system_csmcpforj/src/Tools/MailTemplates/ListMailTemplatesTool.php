<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\MailTemplates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

final class ListMailTemplatesTool extends AbstractTool
{
	use MailTemplatesTrait;

	public function getName(): string { return 'list_mail_templates'; }

	public function getDescription(): string
	{
		return 'System → Mail Templates: every email Joomla and its extensions send (registration, password reset, '
			. 'contact form, …) with its id, extension, title and which languages have a customised version. '
			. 'get_mail_template shows the text; set_mail_template changes it for a language.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'extension' => ['type' => 'string', 'description' => 'e.g. "com_users", "com_contact".'],
				'search'    => ['type' => 'string', 'description' => 'Text in the id or title.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_mails', 'see the mail templates');

		$db   = $this->db;
		$rows = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName(['template_id', 'extension', 'language']))
				->from($db->quoteName('#__mail_templates'))->order($db->quoteName('template_id'))
		)->loadAssocList();

		$templates = [];

		foreach ($rows as $row) {
			$id = (string) $row['template_id'];

			if (isset($arguments['extension']) && $row['extension'] !== $arguments['extension']) {
				continue;
			}

			$templates[$id] ??= ['template_id' => $id, 'extension' => (string) $row['extension'], 'customised_languages' => []];

			if ($row['language'] !== '') {
				$templates[$id]['customised_languages'][] = (string) $row['language'];
			}
		}

		foreach ($templates as $id => &$template) {
			// The admin list's keys: COM_USERS_MAIL_PASSWORD_RESET_TITLE / _DESC.
			\Joomla\Component\Mails\Administrator\Helper\MailsHelper::loadTranslationFiles($template['extension']);
			[$component, $sub]       = explode('.', $id, 2) + [1 => ''];
			$key                     = strtoupper($component . '_MAIL_' . str_replace('.', '_', $sub));
			$template['title']       = Text::_($key . '_TITLE') !== $key . '_TITLE' ? html_entity_decode(Text::_($key . '_TITLE'), ENT_QUOTES, 'UTF-8') : $id;
			$template['description'] = Text::_($key . '_DESC') !== $key . '_DESC' ? html_entity_decode(Text::_($key . '_DESC'), ENT_QUOTES, 'UTF-8') : '';
		}

		unset($template);

		$search = mb_strtolower(trim((string) ($arguments['search'] ?? '')));

		if ($search !== '') {
			$templates = array_filter($templates, static fn (array $t): bool => str_contains(mb_strtolower($t['template_id'] . ' ' . $t['title']), $search));
		}

		return ToolResult::json(['count' => count($templates), 'content_languages' => $this->mtLanguages(), 'templates' => array_values($templates)]);
	}
}
