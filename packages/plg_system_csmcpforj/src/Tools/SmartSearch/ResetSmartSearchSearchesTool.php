<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\SmartSearch;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class ResetSmartSearchSearchesTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'reset_smart_search_searches'; }

	public function getDescription(): string
	{
		return 'Clear all Smart Search statistics (Statistics → Reset): every logged search phrase and count is deleted. '
			. 'Cannot be undone. Pass confirm: true.';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['confirm'], 'properties' => ['confirm' => ['type' => 'boolean']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (($arguments['confirm'] ?? null) !== true) {
			return ToolResult::error('Nothing was reset. Pass confirm: true.');
		}

		$this->requireCoreAction($actor, 'core.delete', 'com_finder', 'reset Smart Search statistics');

		return $this->getModel('com_finder', 'Searches')->reset()
			? ToolResult::json(['ok' => true, 'reset' => true])
			: ToolResult::error('Smart Search could not reset the statistics.');
	}
}
