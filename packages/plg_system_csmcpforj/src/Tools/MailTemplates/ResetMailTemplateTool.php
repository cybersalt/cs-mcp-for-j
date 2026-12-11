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
 * Removes a language's customised version, so Joomla sends the translated
 * default again. The default row (language "") is never touched.
 */
final class ResetMailTemplateTool extends AbstractTool
{
	use MailTemplatesTrait;

	public function getName(): string { return 'reset_mail_template'; }

	public function getDescription(): string
	{
		return 'Remove a mail template\'s customised version for one language, so Joomla sends its default text again. '
			. 'The customised text is deleted for good.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['template_id', 'language'],
			'properties'           => ['template_id' => ['type' => 'string'], 'language' => ['type' => 'string']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_mails', 'change mail templates');
		$this->requireCoreAction($actor, 'core.edit', 'com_mails', 'change mail templates');

		$id       = $this->requireString($arguments, 'template_id');
		$language = $this->requireString($arguments, 'language');

		if (!isset($this->mtRows($id)[$language])) {
			return ToolResult::error('Nothing to reset: "' . $id . '" has no customised ' . $language . ' version.');
		}

		$db = $this->db;
		$db->setQuery(
			$db->getQuery(true)->delete($db->quoteName('#__mail_templates'))
				->where($db->quoteName('template_id') . ' = :id')->where($db->quoteName('language') . ' = :lang')
				->where($db->quoteName('language') . ' != ' . $db->quote(''))
				->bind(':id', $id)->bind(':lang', $language)
		)->execute();

		return ToolResult::json(['ok' => true, 'template_id' => $id, 'language' => $language, 'removed' => $db->getAffectedRows()]);
	}
}
