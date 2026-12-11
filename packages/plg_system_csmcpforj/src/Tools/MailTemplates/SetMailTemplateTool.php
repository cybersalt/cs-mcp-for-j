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
use Joomla\CMS\User\User;

/**
 * Saves a language's version through com_mails' Template model, as the edit
 * screen does. The first save copies the default row and fills in what is
 * given, so a field left out starts from the default text.
 */
final class SetMailTemplateTool extends AbstractTool
{
	use MailTemplatesTrait;

	public function getName(): string { return 'set_mail_template'; }

	public function getDescription(): string
	{
		return 'Customise a mail template for one content language (System → Mail Templates → edit): subject, body '
			. '(plain text) and/or htmlbody, with the template\'s {TAGS}, plus options (sender, reply-to, copy to, HTML '
			. 'layout). Only what you pass changes; a first save starts from the default text. SMTP login details are '
			. 'left to the admin. reset_mail_template goes back to the default.';
	}

	public function getInputSchema(): array
	{
		$text = ['type' => 'string'];

		return [
			'type'       => 'object',
			'required'   => ['template_id', 'language'],
			'properties' => [
				'template_id' => ['type' => 'string'],
				'language'    => ['type' => 'string', 'description' => 'A content language code, e.g. "en-GB".'],
				'subject'     => $text,
				'body'        => ['type' => 'string', 'description' => 'Plain-text body.'],
				'htmlbody'    => ['type' => 'string', 'description' => 'HTML body.'],
				'options'     => [
					'type'                 => 'object',
					'properties'           => [
						'alternative_mailconfig' => ['type' => 'string', 'enum' => ['0', '1'], 'description' => '1 = use the sender below.'],
						'mailfrom'               => $text,
						'fromname'               => $text,
						'replyto'                => $text,
						'replytoname'            => $text,
						'copyto'                 => ['type' => 'string', 'description' => 'Send a copy to these addresses.'],
						'disable_htmllayout'     => ['type' => 'string', 'enum' => ['0', '1']],
						'htmllayout'             => $text,
						'disable_logofile'       => ['type' => 'string', 'enum' => ['0', '1']],
					],
					'additionalProperties' => false,
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_mails', 'change mail templates');
		$this->requireCoreAction($actor, 'core.edit', 'com_mails', 'change mail templates');

		$id       = $this->requireString($arguments, 'template_id');
		$language = $this->requireString($arguments, 'language');
		$rows     = $this->mtRows($id);

		if (!isset($rows[''])) {
			return ToolResult::error('Nothing was saved. No mail template "' . $id . '".');
		}

		if (!isset($this->mtLanguages()[$language])) {
			return ToolResult::error('Nothing was saved. "' . $language . '" is not a content language on this site ('
				. implode(', ', array_keys($this->mtLanguages())) . ').');
		}

		$current = $rows[$language] ?? null;
		$default = $rows[''];

		// Start from the stored version, or from the translated default text.
		$data = [
			'template_id' => $id,
			'language'    => $language,
			'subject'     => $current['subject'] ?? $this->mtTranslate($id, (string) $default['subject'], $language),
			'body'        => $current['body'] ?? $this->mtTranslate($id, (string) $default['body'], $language),
			'htmlbody'    => $current['htmlbody'] ?? ((string) $default['htmlbody'] !== '' ? $this->mtTranslate($id, (string) $default['htmlbody'], $language) : ''),
		];

		foreach (['subject', 'body', 'htmlbody'] as $field) {
			if (array_key_exists($field, $arguments)) {
				$data[$field] = (string) $arguments[$field];
			}
		}

		// The edit screen saves only its own option fields; the default row's
		// "tags" list stays on the default row.
		$params = array_intersect_key(json_decode((string) ($current['params'] ?? $default['params']), true) ?: [], array_flip(self::$mtParams));

		foreach ((array) ($arguments['options'] ?? []) as $key => $value) {
			$params[$key] = (string) $value;
		}

		$data['params'] = $params;

		$model = $this->getModel('com_mails', 'Template');

		if (!$model->save($this->csmcpApplyFormTextFilters($model, $data))) {
			return ToolResult::error('Nothing was saved. com_mails refused: ' . strip_tags((string) $model->getError()));
		}

		$saved = $this->mtRows($id)[$language] ?? [];

		return ToolResult::json(['ok' => true, 'template_id' => $id, 'language' => $language, 'new' => $current === null,
			'subject' => (string) ($saved['subject'] ?? ''), 'options' => $this->mtParamsOut($saved['params'] ?? '{}')]);
	}
}
