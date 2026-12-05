<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\GuidedTours;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/** Delete tours (with their steps, TourModel::delete()) or single steps. */
final class DeleteGuidedTourTool extends AbstractTool
{
	use GuidedToursTrait;

	public function getName(): string { return 'delete_guided_tour'; }

	public function getDescription(): string
	{
		return 'Delete guided tours (their steps go with them) or single steps, for good. type_of + ids. Joomla\'s own '
			. 'tours come back only by reinstalling Joomla\'s files; unpublish them instead if unsure.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['type_of', 'ids'],
			'properties' => [
				'type_of' => ['type' => 'string', 'enum' => ['tour', 'step']],
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 100],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_guidedtours', 'delete guided tours');

		$isTour = $arguments['type_of'] === 'tour';
		$ids    = array_values(array_filter(array_map('intval', (array) $arguments['ids']),
			fn (int $id): bool => $id > 0 && $this->gtRow($isTour ? '#__guidedtours' : '#__guidedtour_steps', $id) !== null));

		if ($ids === []) {
			return ToolResult::error('Nothing was deleted. None of those ids exist.');
		}

		$model = $this->getModel('com_guidedtours', $isTour ? 'Tour' : 'Step');
		$pks   = $ids;

		// Steps (StepModel::canDelete) and the AdminModel default only delete trashed rows.
		if (!$isTour && !$model->publish($pks, -2)) {
			return ToolResult::error('Nothing was deleted. com_guidedtours refused to trash them: ' . strip_tags((string) $model->getError()));
		}

		$pks = $ids;

		if (!$model->delete($pks)) {
			return ToolResult::error('com_guidedtours refused: ' . strip_tags((string) $model->getError()));
		}

		return ToolResult::json(['ok' => true, 'type_of' => $arguments['type_of'], 'deleted' => $ids]);
	}
}
