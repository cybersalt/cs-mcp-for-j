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

/**
 * @partial-save-safe CoreItemsTrait::ciUpdate() always sends id, catid and the title, the only keys NewsfeedModel::save() reads outside its save2copy branch (which needs task=save2copy in the request). Verified 2026-12-04 on Joomla 5.4 and 6.
 */
final class UpdateNewsfeedTool extends AbstractTool
{
	use CoreItemsTrait;

	public function getName(): string { return 'update_newsfeed'; }

	public function getDescription(): string
	{
		return 'Change a news feed. Only what you pass changes; images, params and metadata keys merge into what is '
			. 'stored. Needs Edit on the category (or Edit Own); status, ordering and dates need Edit State; moving '
			. 'needs Create in the new category.';
	}

	public function getInputSchema(): array
	{
		return $this->ciItemSchema(NewsfeedSpec::get(), true);
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		return $this->ciUpdate(NewsfeedSpec::get(), $arguments, $actor);
	}
}
