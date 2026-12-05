<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;

/**
 * Templates: Styles → Delete, through com_templates' StyleModel, which
 * refuses a default style. Menu items set to the style fall back to the
 * default, as in the admin.
 */
final class DeleteTemplateStyleTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'delete_template_style'; }

	public function getDescription(): string
	{
		return 'Delete template styles (Templates: Styles → Delete). A default style can\'t be deleted. Menu items that used '
			. 'a deleted style use the default style again.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['ids'],
			'properties' => ['ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_templates', 'delete template styles');

		$ids  = array_values(array_unique(array_filter(array_map('intval', (array) $arguments['ids']))));
		$db   = $this->db;
		$rows = $db->setQuery($db->getQuery(true)->select($db->quoteName(['id', 'title', 'home']))->from($db->quoteName('#__template_styles'))
			->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->loadAssocList('id');

		$missing = array_values(array_diff($ids, array_map('intval', array_keys($rows))));
		$default = array_values(array_filter($rows, static fn (array $r): bool => (string) $r['home'] !== '0'));

		if ($missing !== [] || $default !== []) {
			return ToolResult::error('Nothing was deleted. ' . ($missing !== [] ? 'No template style with id ' . implode(', ', $missing) . '. ' : '')
				. ($default !== [] ? 'A default style can\'t be deleted: ' . implode(', ', array_column($default, 'title')) . '.' : ''));
		}

		$pks = $ids;

		try {
			$this->getModel('com_templates', 'Style')->delete($pks);
		} catch (\Throwable $e) {
			return ToolResult::error('Not deleted: ' . $this->exceptionTextForClient($e, $actor));
		}

		$left = array_map('intval', $db->setQuery($db->getQuery(true)->select($db->quoteName('id'))->from($db->quoteName('#__template_styles'))
			->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')'))->loadColumn());

		return ToolResult::json(['ok' => $left === [], 'deleted' => array_values(array_diff($ids, $left))] + ($left !== [] ? ['not_deleted' => $left] : []), $left !== []);
	}
}
