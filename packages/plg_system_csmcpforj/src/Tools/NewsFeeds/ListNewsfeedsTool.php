<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\NewsFeeds;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreItems\CoreItemsTrait;
use Joomla\CMS\User\User;

final class ListNewsfeedsTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'list_newsfeeds'; }

	public function getDescription(): string
	{
		return 'List news feeds in Components → News Feeds (com_newsfeeds): name, feed URL, category, status, '
			. 'access, language, items shown, cache time. Filter by text, category, status or language. Default: '
			. 'published and unpublished, newest first.';
	}

	public function getInputSchema(): array
	{
		return $this->ciListSchema(NewsfeedSpec::get());
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciList(NewsfeedSpec::get(), $arguments, $actor);
	}
}
