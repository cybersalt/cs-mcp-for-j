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

final class CreateNewsfeedTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'create_newsfeed'; }

	public function getDescription(): string
	{
		return 'Add a news feed. Required: name, catid (a com_newsfeeds category; list_categories_in) and link (the '
			. 'RSS or Atom URL). Every edit-screen field can be set. Needs Create on the category; status, ordering '
			. 'and publishing dates need Edit State.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(NewsfeedSpec::get(), false);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciCreate(NewsfeedSpec::get(), $arguments, $actor);
	}
}
