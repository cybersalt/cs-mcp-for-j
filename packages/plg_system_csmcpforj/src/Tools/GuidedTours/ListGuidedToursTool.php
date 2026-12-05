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
use Joomla\Database\ParameterType;

final class ListGuidedToursTool extends AbstractTool
{
	use GuidedToursTrait;

	public function getName(): string { return 'list_guided_tours'; }

	public function getDescription(): string
	{
		return 'System → Guided Tours: the admin walkthroughs (Joomla\'s own and your own): title, where they show '
			. '(extensions), start URL, status, autostart, number of steps. Pass id for one tour with all its steps.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'     => ['type' => 'integer'],
				'search' => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_guidedtours', 'see guided tours');

		$db = $this->db;

		if (isset($arguments['id'])) {
			$id   = (int) $arguments['id'];
			$tour = $this->gtRow('#__guidedtours', $id);

			if ($tour === null) {
				return ToolResult::error('No guided tour with id ' . $id . '.');
			}

			$steps = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__guidedtour_steps'))
				->where($db->quoteName('tour_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER)
				->order($db->quoteName('ordering')))->loadAssocList();

			$this->gtLoadTourLanguage($tour['uid'] ?? null, true);

			foreach ($steps as &$step) {
				$step['title_text']       = $this->gtText($step['title']);
				$step['description_text'] = $this->gtText($step['description']);
				$step['params']           = json_decode((string) $step['params'], true) ?: new \stdClass();
			}

			return ToolResult::json($this->gtTourOut($tour) + ['steps' => $steps]);
		}

		$rows = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('t') . '.*', '(SELECT COUNT(*) FROM ' . $db->quoteName('#__guidedtour_steps', 's') . ' WHERE '
					. $db->quoteName('s.tour_id') . ' = ' . $db->quoteName('t.id') . ') AS ' . $db->quoteName('steps')])
				->from($db->quoteName('#__guidedtours', 't'))->order($db->quoteName('t.ordering'))
		)->loadAssocList();

		$out    = [];
		$search = mb_strtolower(trim((string) ($arguments['search'] ?? '')));

		foreach ($rows as $row) {
			$row = $this->gtTourOut($row);

			if ($search !== '' && !str_contains(mb_strtolower($row['title_text'] . ' ' . $row['uid']), $search)) {
				continue;
			}

			$out[] = array_intersect_key($row, array_flip(['id', 'uid', 'title_text', 'url', 'extensions', 'published', 'autostart', 'access', 'language', 'steps']));
		}

		return ToolResult::json(['count' => count($out), 'tours' => $out]);
	}
}
