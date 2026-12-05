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

final class ListWorkflowsTool extends AbstractTool
{
	use WorkflowsTrait;

	public function getName(): string { return 'list_workflows'; }

	public function getDescription(): string
	{
		return 'The workflows for articles (or another extension): title, default, status, how many stages, transitions '
			. 'and items each has, and whether workflows are switched on (Articles → Options → Integration → Enable '
			. 'Workflow). get_workflow shows one with its stages and transitions.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'properties'           => ['extension' => ['type' => 'string', 'description' => 'Default "com_content.article".']],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$extension = $this->wfExtension($arguments);
		$this->requireCoreAction($actor, 'core.manage', $this->wfComponent($extension), 'see workflows');

		$db = $this->db;
		$sub = static fn (string $table, string $alias): string => '(SELECT COUNT(*) FROM ' . $db->quoteName($table, $alias) . ' WHERE '
			. $db->quoteName($alias . '.workflow_id') . ' = ' . $db->quoteName('w.id') . ')';

		$rows = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('w.id'), $db->quoteName('w.title'), $db->quoteName('w.description'), $db->quoteName('w.published'),
					$db->quoteName('w.default'), $sub('#__workflow_stages', 's') . ' AS ' . $db->quoteName('stages'),
					$sub('#__workflow_transitions', 't') . ' AS ' . $db->quoteName('transitions'),
					'(SELECT COUNT(*) FROM ' . $db->quoteName('#__workflow_associations', 'a') . ' JOIN ' . $db->quoteName('#__workflow_stages', 'st')
					. ' ON ' . $db->quoteName('st.id') . ' = ' . $db->quoteName('a.stage_id') . ' WHERE ' . $db->quoteName('st.workflow_id') . ' = '
					. $db->quoteName('w.id') . ') AS ' . $db->quoteName('items')])
				->from($db->quoteName('#__workflows', 'w'))
				->where($db->quoteName('w.extension') . ' = :ext')->bind(':ext', $extension)
				->order($db->quoteName('w.ordering'))
		)->loadAssocList();

		\Joomla\CMS\Factory::getApplication()->getLanguage()->load('com_workflow', JPATH_ADMINISTRATOR);

		foreach ($rows as &$row) {
			$row['title'] = \Joomla\CMS\Language\Text::_($row['title']);
		}

		unset($row);

		return ToolResult::json(['extension' => $extension, 'workflows_enabled' => $this->wfEnabled($extension), 'count' => count($rows), 'workflows' => $rows]);
	}
}
