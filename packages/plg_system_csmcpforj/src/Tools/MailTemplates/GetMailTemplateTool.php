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
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

final class GetMailTemplateTool extends AbstractTool
{
	use MailTemplatesTrait;

	public function getName(): string { return 'get_mail_template'; }

	public function getDescription(): string
	{
		return 'One mail template: the default subject and body (translated for the language), the customised version '
			. 'for that language if there is one, the {TAGS} it can use, and its options. Whether plain-text body or '
			. 'htmlbody is sent depends on Mail Templates Options (mail_style).';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['template_id'],
			'properties' => [
				'template_id' => ['type' => 'string', 'description' => 'e.g. "com_users.registration.user.admin_activation".'],
				'language'    => ['type' => 'string', 'description' => 'Content language code, e.g. "en-GB". Default en-GB.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_mails', 'see the mail templates');

		$id       = $this->requireString($arguments, 'template_id');
		$language = (string) ($arguments['language'] ?? 'en-GB');
		$rows     = $this->mtRows($id);

		if (!isset($rows[''])) {
			return ToolResult::error('No mail template "' . $id . '". list_mail_templates lists them.');
		}

		$default = $rows[''];
		$custom  = $rows[$language] ?? null;
		$options = ComponentHelper::getParams('com_mails');

		return ToolResult::json([
			'template_id' => $id,
			'extension'   => (string) $default['extension'],
			'language'    => $language,
			'mail_style'  => (string) $options->get('mail_style', 'plaintext'),
			'default'     => [
				'subject'  => $this->mtTranslate($id, (string) $default['subject'], $language),
				'body'     => $this->mtTranslate($id, (string) $default['body'], $language),
				'htmlbody' => (string) $default['htmlbody'] !== '' ? $this->mtTranslate($id, (string) $default['htmlbody'], $language) : '',
			],
			'customised'  => $custom === null ? null : [
				'subject'  => (string) $custom['subject'],
				'body'     => (string) $custom['body'],
				'htmlbody' => (string) $custom['htmlbody'],
				'options'  => $this->mtParamsOut($custom['params']),
			],
			'tags'        => $this->mtParamsOut($default['params'])['tags'] ?? [],
			'customised_languages' => array_values(array_filter(array_keys($rows), static fn ($l): bool => $l !== '')),
		]);
	}
}
