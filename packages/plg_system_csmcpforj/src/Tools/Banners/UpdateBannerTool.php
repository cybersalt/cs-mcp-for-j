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

final class UpdateBannerTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'update_banner'; }

	public function getDescription(): string
	{
		return 'Change a banner. Only what you pass changes; params merge into what is stored. impmade: 0 and '
			. 'clicks: 0 reset the counts. Needs Edit on the category (or Edit Own); status, pinned, ordering and '
			. 'dates need Edit State.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(BannerSpec::get(), true);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciUpdate(BannerSpec::get(), $arguments, $actor);
	}
}
