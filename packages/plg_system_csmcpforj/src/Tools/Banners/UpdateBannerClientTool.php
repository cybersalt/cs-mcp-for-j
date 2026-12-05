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

/**
 * @partial-save-safe ClientModel has no save() of its own; AdminModel::save() binds only supplied keys. Verified 2026-12-04.
 */
final class UpdateBannerClientTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'update_banner_client'; }

	public function getDescription(): string
	{
		return 'Change a banner client. Only what you pass changes. Needs Edit on Banners; status needs Edit State.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(BannerClientSpec::get(), true);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciUpdate(BannerClientSpec::get(), $arguments, $actor);
	}
}
