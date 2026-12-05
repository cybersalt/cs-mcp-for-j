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

final class ListUserNotesTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'list_user_notes'; }

	public function getDescription(): string
	{
		return 'List User Notes (Users → User Notes): subject, the user it is about, category, status, review date. '
			. 'Filter by user_id, text, category or status. Default: published and unpublished, newest first.';
	}

	public function getInputSchema(): array
	{
		return $this->ciListSchema(UserNoteSpec::get());
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciList(UserNoteSpec::get(), $arguments, $actor);
	}
}
