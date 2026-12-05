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

final class CreateBannerClientTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'create_banner_client'; }

	public function getDescription(): string
	{
		return 'Add a banner client. Required: name; the admin form also requires contact and email. Needs Create on '
			. 'Banners; status needs Edit State.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(BannerClientSpec::get(), false);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciCreate(BannerClientSpec::get(), $arguments, $actor);
	}
}
