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
 * Through com_messages' Message model: the recipient must be able to log in
 * to the administrator and use Private Messages, a locked inbox refuses, and
 * the recipient gets the usual email when their settings say so.
 */
final class SendPrivateMessageTool extends AbstractTool
{
	use PrivateMessagesTrait;

	public function getName(): string { return 'send_private_message'; }

	public function getDescription(): string
	{
		return 'Send a private message from the connected account to another administrator (Users → Private Messages). '
			. 'The recipient must be able to log in to the administrator; they get an email too if their settings say '
			. 'so. Ask the user before sending.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['to_user_id', 'subject', 'message'],
			'properties' => [
				'to_user_id' => ['type' => 'integer', 'description' => 'The recipient (list_users).'],
				'subject'    => ['type' => 'string'],
				'message'    => ['type' => 'string', 'description' => 'HTML.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->pmRequireAccess($actor);

		// So the model's refusals read as text, not language keys.
		\Joomla\CMS\Factory::getApplication()->getLanguage()->load('com_messages', JPATH_ADMINISTRATOR);

		$result = $this->saveAdminModel($this->getModel('com_messages', 'Message'), [
			'message_id'   => 0,
			'user_id_from' => (int) $actor->id,
			'user_id_to'   => $this->requirePositiveInt($arguments, 'to_user_id'),
			'subject'      => $this->requireString($arguments, 'subject'),
			// message.xml's filter: the model alone would store any script as given,
			// and Joomla's message view prints the body unescaped.
			'message'      => \Joomla\CMS\Component\ComponentHelper::filterText($this->requireString($arguments, 'message')),
		]);

		if (!$result['ok']) {
			return ToolResult::error('Nothing was sent. com_messages refused it: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		return ToolResult::json(['ok' => true, 'id' => $result['id']]);
	}
}
