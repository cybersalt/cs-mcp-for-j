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

final class DeleteBannerTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'delete_banner'; }

	public function getDescription(): string
	{
		return 'Trash banners (default), or delete them for good with permanent: true. Pass id or ids.';
	}

	public function getInputSchema(): array
	{
		return $this->ciDeleteSchema();
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciDelete(BannerSpec::get(), $arguments, $actor);
	}
}
