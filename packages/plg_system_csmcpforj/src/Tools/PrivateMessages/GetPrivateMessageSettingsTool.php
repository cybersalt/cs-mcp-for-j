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

final class GetPrivateMessageSettingsTool extends AbstractTool
{
	use PrivateMessagesTrait;

	public function getName(): string { return 'get_private_message_settings'; }

	public function getDescription(): string
	{
		return 'The connected account\'s Private Messages settings (My Settings): inbox locked, email on a new message, '
			. 'and after how many days read messages are deleted (auto-purge).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->pmRequireAccess($actor);

		return ToolResult::json($this->pmSettings((int) $actor->id));
	}
}
