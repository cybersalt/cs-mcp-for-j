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

final class UpdateContactTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'update_contact'; }

	public function getDescription(): string
	{
		return 'Change a contact. Only the fields you pass change; params and metadata keys merge into what is '
			. 'stored. Needs Edit on the category (or Edit Own on a contact you created); status, featured and '
			. 'ordering need Edit State; moving to another category needs Create there.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(ContactSpec::get(), true);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciUpdate(ContactSpec::get(), $arguments, $actor);
	}
}
