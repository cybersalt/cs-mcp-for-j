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

/** The Tours list's Duplicate button (TourModel::duplicate(), steps included). */
final class DuplicateGuidedTourTool extends AbstractTool
{
	use GuidedToursTrait;

	public function getName(): string { return 'duplicate_guided_tour'; }

	public function getDescription(): string
	{
		return 'Copy guided tours with all their steps (the Duplicate button), e.g. to adapt one of Joomla\'s tours. The '
			. 'copies are unpublished. Pass ids.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['ids'],
			'properties'           => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 20]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.create', 'com_guidedtours', 'copy guided tours');

		$db     = $this->db;
		$before = (int) $db->setQuery($db->getQuery(true)->select('MAX(id)')->from($db->quoteName('#__guidedtours')))->loadResult();
		$pks    = array_values(array_filter(array_map('intval', (array) $arguments['ids'])));
		$model  = $this->getModel('com_guidedtours', 'Tour');

		if ($pks === [] || !$model->duplicate($pks)) {
			return ToolResult::error('Nothing was copied: ' . strip_tags((string) $model->getError()));
		}

		$new = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'title']))->from($db->quoteName('#__guidedtours'))
			->where($db->quoteName('id') . ' > ' . $before))->loadAssocList();

		return ToolResult::json(['ok' => true, 'copies' => $new]);
	}
}
