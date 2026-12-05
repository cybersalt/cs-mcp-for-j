<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Workflows;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;
use Joomla\CMS\Workflow\Workflow;

/**
 * Runs a transition through Joomla's Workflow class, as the article list's
 * transition buttons do: it checks Execute Transition, moves the items to the
 * new stage, and the workflow plugins do the rest (publish, feature, notify).
 */
final class RunWorkflowTransitionTool extends AbstractTool
{
	use WorkflowsTrait;

	public function getName(): string { return 'run_workflow_transition'; }

	public function getDescription(): string
	{
		return 'Move articles (or other items) along their workflow by running a transition (get_item_workflow lists the '
			. 'ones available). The transition\'s options apply: it may publish, feature or notify. Needs Execute '
			. 'Transition on it. Pass item_ids and transition_id.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['item_ids', 'transition_id'],
			'properties' => [
				'item_ids'      => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200],
				'transition_id' => ['type' => 'integer'],
				'extension'     => ['type' => 'string', 'description' => 'Default "com_content.article".'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$extension = $this->wfExtension($arguments);

		if (!$this->wfEnabled($extension)) {
			return ToolResult::error('Nothing was changed. Workflows are switched off for ' . $this->wfComponent($extension)
				. ' (Options → Integration → Enable Workflow).');
		}

		$transitionId = $this->requirePositiveInt($arguments, 'transition_id');
		$this->requireCoreAction($actor, 'core.execute.transition', $this->wfComponent($extension) . '.transition.' . $transitionId, 'run transition ' . $transitionId);

		$ids      = array_values(array_unique(array_filter(array_map('intval', (array) $arguments['item_ids']), static fn (int $id): bool => $id > 0)));
		$workflow = new Workflow($extension);

		if ($ids === [] || !$workflow->getValidTransition($ids, $transitionId)) {
			return ToolResult::error('Nothing was changed. Transition ' . $transitionId . ' is not available for those items from their '
				. 'current stage (get_item_workflow lists what is).');
		}

		if (!$workflow->executeTransition($ids, $transitionId)) {
			return ToolResult::error('Nothing was changed. Joomla refused the transition.');
		}

		return ToolResult::json(['ok' => true, 'transition_id' => $transitionId, 'items' => $ids]);
	}
}
