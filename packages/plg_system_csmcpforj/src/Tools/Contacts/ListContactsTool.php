<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Contacts;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreItems\CoreItemsTrait;
use Joomla\CMS\User\User;

final class ListContactsTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'list_contacts'; }

	public function getDescription(): string
	{
		return 'List contacts in Components → Contacts (com_contact): name, position, email, phone, category, '
			. 'status, featured, language, linked user. Filter by text, category, status, featured, language or '
			. 'linked user. Default: published and unpublished, newest first.';
	}

	public function getInputSchema(): array
	{
		return $this->ciListSchema(ContactSpec::get());
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciList(ContactSpec::get(), $arguments, $actor);
	}
}
