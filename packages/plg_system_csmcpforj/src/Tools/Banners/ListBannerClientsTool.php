<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Banners;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreItems\CoreItemsTrait;
use Joomla\CMS\User\User;

final class ListBannerClientsTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'list_banner_clients'; }

	public function getDescription(): string
	{
		return 'List banner clients in Components → Banners → Clients: name, contact, email, status, purchase type, '
			. 'tracking. Filter by text or status.';
	}

	public function getInputSchema(): array
	{
		return $this->ciListSchema(BannerClientSpec::get());
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciList(BannerClientSpec::get(), $arguments, $actor);
	}
}
