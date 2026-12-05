<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\PrivateMessages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * ConfigModel::save() deletes the user's settings and writes back only what
 * it is given, so the stored ones are merged in first: a partial update
 * keeps the rest.
 */
final class SetPrivateMessageSettingsTool extends AbstractTool
{
	use PrivateMessagesTrait;

	public function getName(): string { return 'set_private_message_settings'; }

	public function getDescription(): string
	{
		return 'Change the connected account\'s Private Messages settings: lock (refuse new messages), mail_on_new (email '
			. 'me about new messages), auto_purge (days before read messages are deleted). Only what you pass changes.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'lock'        => ['type' => 'boolean'],
				'mail_on_new' => ['type' => 'boolean'],
				'auto_purge'  => ['type' => 'integer', 'minimum' => 0, 'description' => 'Days.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->pmRequireAccess($actor);

		if ($arguments === []) {
			return ToolResult::error('Nothing was saved. Pass lock, mail_on_new or auto_purge.');
		}

		$settings = array_merge($this->pmSettings((int) $actor->id), $arguments);
		$model    = $this->getModel('com_messages', 'Config');
		$model->setState('user.id', (int) $actor->id);

		$ok = $model->save([
			'lock'        => (int) (bool) $settings['lock'],
			'mail_on_new' => (int) (bool) $settings['mail_on_new'],
			'auto_purge'  => max(0, (int) $settings['auto_purge']),
		]);

		return $ok
			? ToolResult::json(['ok' => true] + $this->pmSettings((int) $actor->id))
			: ToolResult::error('Nothing was saved. com_messages refused: ' . strip_tags((string) $model->getError()));
	}
}
