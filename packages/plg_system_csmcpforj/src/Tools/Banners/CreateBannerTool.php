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

final class CreateBannerTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'create_banner'; }

	public function getDescription(): string
	{
		return 'Add a banner. Required: name and catid (a com_banners category; list_categories_in). An image banner '
			. '(type 0) takes params.imageurl, width, height and alt; a custom banner (type 1) takes '
			. 'custombannercode. Needs Create on the category; status, pinned, ordering and dates need Edit State.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(BannerSpec::get(), false);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciCreate(BannerSpec::get(), $arguments, $actor);
	}
}
