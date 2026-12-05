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
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

final class GetItemWorkflowTool extends AbstractTool
{
	use WorkflowsTrait;

	public function getName(): string { return 'get_item_workflow'; }

	public function getDescription(): string
	{
		return 'Where an article (or another item) is in its workflow: its stage, the workflow, and the transitions it can '
			. 'take next (the same list as the article list\'s workflow button), with the ones you may run marked.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['item_id'],
			'properties'           => ['item_id' => ['type' => 'integer'], 'extension' => ['type' => 'string', 'description' => 'Default "com_content.article".']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$extension = $this->wfExtension($arguments);
		$component = $this->wfComponent($extension);
		$this->requireCoreAction($actor, 'core.manage', $component, 'see workflows');

		$itemId = $this->requirePositiveInt($arguments, 'item_id');
		$db     = $this->db;
		$stage  = $db->setQuery(
			$db->getQuery(true)->select([$db->quoteName('s.id'), $db->quoteName('s.title'), $db->quoteName('s.workflow_id'), $db->quoteName('w.title', 'workflow')])
				->from($db->quoteName('#__workflow_associations', 'a'))
				->join('INNER', $db->quoteName('#__workflow_stages', 's') . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('a.stage_id'))
				->join('INNER', $db->quoteName('#__workflows', 'w') . ' ON ' . $db->quoteName('w.id') . ' = ' . $db->quoteName('s.workflow_id'))
				->where($db->quoteName('a.item_id') . ' = :id')->where($db->quoteName('a.extension') . ' = :ext')
				->bind(':id', $itemId, ParameterType::INTEGER)->bind(':ext', $extension)
		)->loadAssoc();

		if ($stage === null) {
			return ToolResult::json(['item_id' => $itemId, 'extension' => $extension, 'stage' => null, 'workflows_enabled' => $this->wfEnabled($extension),
				'note' => 'This item has no workflow stage (workflows off, or the item was made before they were switched on).']);
		}

		\Joomla\CMS\Factory::getApplication()->getLanguage()->load('com_workflow', JPATH_ADMINISTRATOR);
		$stageId    = (int) $stage['id'];
		$workflowId = (int) $stage['workflow_id'];
		$rows       = $db->setQuery(
			$db->getQuery(true)->select($db->quoteName(['t.id', 't.title', 't.to_stage_id']))
				->select($db->quoteName('s.title', 'to_stage'))
				->from($db->quoteName('#__workflow_transitions', 't'))
				->join('LEFT', $db->quoteName('#__workflow_stages', 's') . ' ON ' . $db->quoteName('s.id') . ' = ' . $db->quoteName('t.to_stage_id'))
				->where($db->quoteName('t.workflow_id') . ' = :wid')->where($db->quoteName('t.published') . ' = 1')
				->whereIn($db->quoteName('t.from_stage_id'), [-1, $stageId], ParameterType::INTEGER)
				->where($db->quoteName('t.to_stage_id') . ' != :sid')
				->bind(':wid', $workflowId, ParameterType::INTEGER)->bind(':sid', $stageId, ParameterType::INTEGER)
		)->loadAssocList();

		foreach ($rows as &$row) {
			$row['title']    = Text::_($row['title']);
			$row['to_stage'] = Text::_((string) $row['to_stage']);
			$row['allowed']  = $actor->authorise('core.execute.transition', $component . '.transition.' . (int) $row['id']);
		}

		return ToolResult::json([
			'item_id'     => $itemId,
			'extension'   => $extension,
			'stage'       => ['id' => $stageId, 'title' => Text::_($stage['title'])],
			'workflow'    => ['id' => $workflowId, 'title' => Text::_($stage['workflow'])],
			'transitions' => $rows,
		]);
	}
}
