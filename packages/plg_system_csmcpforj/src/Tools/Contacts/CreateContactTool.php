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

final class CreateContactTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'create_contact'; }

	public function getDescription(): string
	{
		return 'Add a contact in Components → Contacts. Required: name and catid (a com_contact category; '
			. 'list_categories_in). Every field on the edit screen can be set, including the Display, Links and '
			. 'Form options (params) and tags. Needs Create on the category; status, featured and ordering need '
			. 'Edit State. Language associations: see the associations tools.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(ContactSpec::get(), false);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciCreate(ContactSpec::get(), $arguments, $actor);
	}
}
