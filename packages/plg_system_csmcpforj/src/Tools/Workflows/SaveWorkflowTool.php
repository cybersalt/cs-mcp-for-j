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

/**
 * Create or change a workflow, a stage or a transition: one tool, since the
 * three share their shape and permissions (Create on the component; Edit and
 * Edit State on the item's asset). "default" goes through the model's
 * setDefault(), as the admin's Default button does.
 */
final class SaveWorkflowTool extends AbstractTool
{
	use WorkflowsTrait;

	private const TYPES = [
		'workflow'   => ['model' => 'Workflow', 'table' => '#__workflows', 'asset' => 'workflow'],
		'stage'      => ['model' => 'Stage', 'table' => '#__workflow_stages', 'asset' => 'stage'],
		'transition' => ['model' => 'Transition', 'table' => '#__workflow_transitions', 'asset' => 'transition'],
	];

	public function getName(): string { return 'save_workflow'; }

	public function getDescription(): string
	{
		return 'Create (no id) or change (id) a workflow, a stage or a transition. type "workflow": title, description, '
			. 'extension (default com_content.article). type "stage" or "transition": workflow_id; a transition also needs '
			. 'from_stage_id (-1 = any stage) and to_stage_id, and its options set what it does (e.g. {"publishing": "1"} '
			. 'publishes the article, {"featuring": "1"}, {"notification_send_mail": "1"}). published, and default for a '
			. 'workflow or stage, need Edit State. Only what you pass changes.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['type'],
			'properties' => [
				'type'          => ['type' => 'string', 'enum' => array_keys(self::TYPES)],
				'id'            => ['type' => 'integer'],
				'extension'     => ['type' => 'string'],
				'workflow_id'   => ['type' => 'integer'],
				'title'         => ['type' => 'string'],
				'description'   => ['type' => 'string'],
				'published'     => ['type' => 'integer', 'enum' => [1, 0]],
				'default'       => ['type' => 'boolean', 'description' => 'Make this the default workflow / the workflow\'s first stage.'],
				'from_stage_id' => ['type' => 'integer'],
				'to_stage_id'   => ['type' => 'integer'],
				'options'       => ['type' => 'object', 'description' => 'Transition options; keys merge into what is stored.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$type = (string) $arguments['type'];
		$cfg  = self::TYPES[$type];
		$id   = (int) ($arguments['id'] ?? 0);
		$row  = $id > 0 ? $this->wfRow($cfg['table'], $id) : null;

		if ($id > 0 && $row === null) {
			return ToolResult::error('Nothing was saved. No ' . $type . ' with id ' . $id . '.');
		}

		$workflowId = $type === 'workflow' ? $id : (int) ($row['workflow_id'] ?? $arguments['workflow_id'] ?? 0);
		$extension  = $type === 'workflow'
			? (string) ($row['extension'] ?? $this->wfExtension($arguments))
			: (string) $this->wfWorkflow($workflowId)['extension'];
		$component  = $this->wfComponent($extension);
		$asset      = $component . '.' . $cfg['asset'] . '.' . $id;

		if ($id > 0) {
			if (array_diff(array_keys($arguments), ['type', 'id', 'published', 'default']) !== []) {
				$this->requireCoreAction($actor, 'core.edit', $asset, 'edit this ' . $type);
			}
		} else {
			$this->requireCoreAction($actor, 'core.create', $component, 'add a ' . $type);

			if (trim((string) ($arguments['title'] ?? '')) === '') {
				return ToolResult::error('Nothing was saved. A new ' . $type . ' needs a title.');
			}

			if ($type === 'transition' && (!isset($arguments['from_stage_id']) || !isset($arguments['to_stage_id']))) {
				return ToolResult::error('Nothing was saved. A new transition needs from_stage_id and to_stage_id.');
			}
		}

		if (array_key_exists('published', $arguments) || !empty($arguments['default'])) {
			$this->requireCoreAction($actor, 'core.edit.state', $id > 0 ? $asset : $component, 'change the status of this ' . $type);
		}

		$data = ['id' => $id];

		foreach (['title', 'description', 'published', 'from_stage_id', 'to_stage_id'] as $key) {
			if (array_key_exists($key, $arguments)) {
				$data[$key] = is_string($arguments[$key]) ? $arguments[$key] : (int) $arguments[$key];
			}
		}

		// Strict MySQL (Joomla 5's default) has no default for description.
		if ($row === null) {
			$data += ['description' => ''];
		}

		if ($type === 'workflow') {
			$data['extension'] = $extension;
		} else {
			$data['workflow_id'] = $workflowId;
		}

		if ($type === 'transition') {
			foreach (['from_stage_id', 'to_stage_id'] as $key) {
				$stage = (int) ($data[$key] ?? $row[$key] ?? 0);

				if (!($key === 'from_stage_id' && $stage === -1) && ($this->wfRow('#__workflow_stages', $stage)['workflow_id'] ?? null) != $workflowId) {
					return ToolResult::error('Nothing was saved. ' . $key . ' ' . $stage . ' is not a stage of workflow ' . $workflowId . '.');
				}
			}

			$data['options'] = array_merge(json_decode((string) ($row['options'] ?? '{}'), true) ?: [], (array) ($arguments['options'] ?? []));
		}

		// Partial updates: the models bind the whole row, so give them the rest.
		if ($row !== null) {
			$data += array_intersect_key($row, array_flip(['title', 'description', 'published', 'from_stage_id', 'to_stage_id']));
		}

		$this->wfRequest($extension, $workflowId);
		$model  = $this->getModel('com_workflow', $cfg['model']);
		$result = $this->saveAdminModel($model, $data);

		if ($result['id'] <= 0 && $id === 0) {
			return ToolResult::error('Nothing was saved. com_workflow refused: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		$savedId = $id > 0 ? $id : $result['id'];

		if (!empty($arguments['default']) && $type !== 'transition') {
			$this->getModel('com_workflow', $cfg['model'])->setDefault($savedId, 1);
		}

		return ToolResult::json(['ok' => $result['ok'], 'type' => $type, 'id' => $savedId, $type => $this->wfRow($cfg['table'], $savedId)]
			+ ($result['ok'] || $result['error'] === '' ? [] : ['warning' => strip_tags($result['error'])]));
	}
}
