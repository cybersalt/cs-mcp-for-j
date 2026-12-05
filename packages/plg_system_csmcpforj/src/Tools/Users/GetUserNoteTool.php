<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreItems\CoreItemsTrait;
use Joomla\CMS\User\User;

final class GetUserNoteTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'get_user_note'; }

	public function getDescription(): string
	{
		return 'One user note by id: subject, body, the user it is about, category, status, review and publishing '
			. 'dates.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciGet(UserNoteSpec::get(), $arguments, $actor);
	}
}
