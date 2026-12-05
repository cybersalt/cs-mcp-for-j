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

final class GetContactTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'get_contact'; }

	public function getDescription(): string
	{
		return 'One contact by id: every field on its edit screen (address, phones, misc, image, links, display and '
			. 'form options in params, metadata), its category, tags and custom field values.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciGet(ContactSpec::get(), $arguments, $actor);
	}
}
