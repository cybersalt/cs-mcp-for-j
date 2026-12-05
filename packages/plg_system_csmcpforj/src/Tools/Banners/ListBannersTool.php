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

final class ListBannersTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'list_banners'; }

	public function getDescription(): string
	{
		return 'List banners in Components → Banners: name, type (image or custom), category, client, status, '
			. 'pinned, language, click URL, impressions bought / made, clicks, purchase type, publishing dates. '
			. 'Filter by text, category, client, status, pinned or language; sort by clicks or impressions.';
	}

	public function getInputSchema(): array
	{
		return $this->ciListSchema(BannerSpec::get());
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciList(BannerSpec::get(), $arguments, $actor);
	}
}
