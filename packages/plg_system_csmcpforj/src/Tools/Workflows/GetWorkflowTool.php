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

final class GetWorkflowTool extends AbstractTool
{
	use WorkflowsTrait;

	public function getName(): string { return 'get_workflow'; }

	public function getDescription(): string
	{
		return 'One workflow with its stages (id, title, default, items in it) and transitions (id, title, from stage → '
			. 'to stage, "-1" = from any stage, and their options: the status / featured change and notification each '
			. 'transition makes).';
	}

	public function getInputSchema(): array
	{
		return ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']], 'additionalProperties' => false];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id       = $this->requirePositiveInt($arguments, 'id');
		$workflow = $this->wfWorkflow($id);
		$this->requireCoreAction($actor, 'core.manage', $this->wfComponent((string) $workflow['extension']), 'see workflows');

		\Joomla\CMS\Factory::getApplication()->getLanguage()->load('com_workflow', JPATH_ADMINISTRATOR);

		$db     = $this->db;
		$stages = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('s.id'), $db->quoteName('s.title'), $db->quoteName('s.description'), $db->quoteName('s.published'), $db->quoteName('s.default'),
					'(SELECT COUNT(*) FROM ' . $db->quoteName('#__workflow_associations', 'a') . ' WHERE ' . $db->quoteName('a.stage_id') . ' = ' . $db->quoteName('s.id') . ') AS ' . $db->quoteName('items')])
				->from($db->quoteName('#__workflow_stages', 's'))
				->where($db->quoteName('s.workflow_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER)
				->order($db->quoteName('s.ordering'))
		)->loadAssocList();

		foreach ($stages as &$stage) {
			$stage['title'] = Text::_($stage['title']);
		}

		unset($stage);

		$transitions = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['id', 'title', 'description', 'published', 'from_stage_id', 'to_stage_id', 'options']))
				->from($db->quoteName('#__workflow_transitions'))
				->where($db->quoteName('workflow_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER)
				->order($db->quoteName('ordering'))
		)->loadAssocList();

		foreach ($transitions as &$transition) {
			$transition['title']   = Text::_($transition['title']);
			$transition['options'] = json_decode((string) $transition['options'], true) ?: new \stdClass();
		}

		$workflow['title']       = Text::_($workflow['title']);
		$workflow['stages']      = $stages;
		$workflow['transitions'] = $transitions;
		$workflow['workflows_enabled'] = $this->wfEnabled((string) $workflow['extension']);

		return ToolResult::json($workflow);
	}
}
