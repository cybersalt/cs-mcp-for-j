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

/**
 * Create or change a tour (type "tour") or one of its steps (type "step")
 * through com_guidedtours' Tour / Step models. Autostart goes through the
 * model's setAutostart(), as the list's toggle does.
 */
final class SaveGuidedTourTool extends AbstractTool
{
	use GuidedToursTrait;

	private const TOUR_FIELDS = ['title', 'description', 'url', 'extensions', 'published', 'access', 'language', 'note'];
	private const STEP_FIELDS = ['title', 'description', 'position', 'target', 'type', 'interactive_type', 'url', 'published', 'language', 'note', 'params'];

	public function getName(): string { return 'save_guided_tour'; }

	public function getDescription(): string
	{
		return 'Create (no id) or change (id) a guided tour or a step. Tour: title, description, url (where it starts, '
			. 'e.g. "administrator/index.php?option=com_content&view=articles"), extensions (where it is offered, e.g. '
			. '["com_content"] or ["*"]), published, access, language, autostart. Step: tour_id, title, description, target '
			. '(CSS selector of the element it points at, "" for none), position (top/bottom/left/right/center), type (0 next, '
			. '1 redirect to url, 2 interactive), interactive_type (1 form submit, 2 text field, 3 other, 4 button, 5 checkbox, '
			. '6 select), params {required, requiredvalue}. Only what you pass changes.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['type_of'],
			'properties' => [
				'type_of'          => ['type' => 'string', 'enum' => ['tour', 'step']],
				'id'               => ['type' => 'integer'],
				'tour_id'          => ['type' => 'integer', 'description' => 'For a new step.'],
				'title'            => ['type' => 'string'],
				'description'      => ['type' => 'string', 'description' => 'HTML.'],
				'url'              => ['type' => 'string'],
				'extensions'       => ['type' => 'array', 'items' => ['type' => 'string']],
				'published'        => ['type' => 'integer', 'enum' => [1, 0]],
				'access'           => ['type' => 'integer'],
				'language'         => ['type' => 'string'],
				'note'             => ['type' => 'string'],
				'autostart'        => ['type' => 'boolean', 'description' => 'Tour only: start it automatically the first time.'],
				'position'         => ['type' => 'string', 'enum' => ['top', 'bottom', 'left', 'right', 'center']],
				'target'           => ['type' => 'string'],
				'type'             => ['type' => 'integer', 'enum' => [0, 1, 2]],
				'interactive_type' => ['type' => 'integer', 'enum' => [1, 2, 3, 4, 5, 6]],
				'params'           => ['type' => 'object'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$isTour = $arguments['type_of'] === 'tour';
		$table  = $isTour ? '#__guidedtours' : '#__guidedtour_steps';
		$id     = (int) ($arguments['id'] ?? 0);
		$row    = $id > 0 ? $this->gtRow($table, $id) : null;

		if ($id > 0 && $row === null) {
			return ToolResult::error('Nothing was saved. No ' . $arguments['type_of'] . ' with id ' . $id . '.');
		}

		$this->requireCoreAction($actor, $id > 0 ? 'core.edit' : 'core.create', 'com_guidedtours', ($id > 0 ? 'edit' : 'add') . ' guided tours');

		if (array_key_exists('published', $arguments) || array_key_exists('autostart', $arguments)) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_guidedtours', 'change a tour\'s status');
		}

		$fields = $isTour ? self::TOUR_FIELDS : self::STEP_FIELDS;
		$data   = ['id' => $id];

		foreach ($fields as $key) {
			if (array_key_exists($key, $arguments)) {
				$data[$key] = $arguments[$key];
			}
		}

		if ($row !== null) {
			foreach ($fields as $key) {
				if (!array_key_exists($key, $data) && array_key_exists($key, $row)) {
					$data[$key] = in_array($key, ['extensions', 'params'], true) ? (json_decode((string) $row[$key], true) ?: []) : $row[$key];
				}
			}
		} elseif (trim((string) ($arguments['title'] ?? '')) === '') {
			return ToolResult::error('Nothing was saved. A new ' . $arguments['type_of'] . ' needs a title.');
		}

		// The form's defaults; TourModel::save() needs a language, and strict
		// MySQL (Joomla 5) refuses a null note.
		$data['language'] ??= '*';
		$data['published'] ??= 1;
		$data['note'] ??= '';

		if ($isTour) {
			$data['extensions'] ??= ['*'];
			$data['description'] ??= '';
			$data['url'] ??= '';
			$data['access'] ??= 1;
			$data['autostart'] ??= (int) ($row['autostart'] ?? 0);
		} else {
			$data['target'] ??= '';
			$data['url'] ??= '';
			$data['position'] ??= 'center';
			$data['type'] ??= 0;
			$data['interactive_type'] ??= 1;
			$data['params'] ??= [];
			$tourId = (int) ($row['tour_id'] ?? $arguments['tour_id'] ?? 0);

			if ($this->gtRow('#__guidedtours', $tourId) === null) {
				return ToolResult::error('Nothing was saved. A step needs the tour_id of an existing tour.');
			}

			$data['tour_id'] = $tourId;
			$data['description'] ??= '';
		}

		$model  = $this->getModel('com_guidedtours', $isTour ? 'Tour' : 'Step');
		$result = $this->saveAdminModel($model, $data);
		$saved  = $id > 0 ? $id : $result['id'];

		if (!$result['ok'] || $saved <= 0) {
			return ToolResult::error('Nothing was saved. com_guidedtours refused: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		if ($isTour && array_key_exists('autostart', $arguments)) {
			$this->getModel('com_guidedtours', 'Tour')->setAutostart($saved, $arguments['autostart'] ? 1 : 0);
		}

		$out = $this->gtRow($table, $saved);

		return ToolResult::json(['ok' => true, 'id' => $saved, $arguments['type_of'] => $isTour ? $this->gtTourOut($out) : $out]);
	}
}
