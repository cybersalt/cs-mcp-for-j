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

final class DeleteSmartSearchFilterTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'delete_smart_search_filter'; }

	public function getDescription(): string
	{
		return 'Delete Smart Search filters for good. Pass id or ids. A search page or module using one shows all results '
			. 'again.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => ['id' => ['type' => 'integer'], 'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_finder', 'delete Smart Search filters');

		$ids = $this->ssIds($arguments);

		if ($ids === []) {
			return ToolResult::error('Nothing was deleted. Pass id or ids.');
		}

		$model = $this->getModel('com_finder', 'Filter');
		$pks   = $ids;

		return $model->delete($pks)
			? ToolResult::json(['ok' => true, 'deleted' => $ids])
			: ToolResult::error('Smart Search refused: ' . strip_tags((string) $model->getError()));
	}
}
