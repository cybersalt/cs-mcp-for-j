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

final class GetBannerTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'get_banner'; }

	public function getDescription(): string
	{
		return 'One banner by id: every field on its edit screen (image or custom code, click URL, client, tracking, '
			. 'impressions, clicks, keywords, dates) and its category.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciGet(BannerSpec::get(), $arguments, $actor);
	}
}
