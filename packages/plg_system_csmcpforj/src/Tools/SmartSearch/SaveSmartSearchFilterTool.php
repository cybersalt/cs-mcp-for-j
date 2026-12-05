<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\SmartSearch;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Create or change a Smart Search filter through com_finder's Filter model,
 * as FilterController::save() does (node ids as an int list, the date
 * options in params).
 */
final class SaveSmartSearchFilterTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'save_smart_search_filter'; }

	public function getDescription(): string
	{
		return 'Create a Smart Search filter (no id) or change one (id): title, status, the content map node ids it limits '
			. 'searches to (list_smart_search_maps; replaces the list when given), and its date options. Only what you '
			. 'pass changes. Needs Create or Edit on Smart Search.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'id'       => ['type' => 'integer'],
				'title'    => ['type' => 'string'],
				'alias'    => ['type' => 'string'],
				'state'    => ['type' => 'integer', 'enum' => [1, 0]],
				'node_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
				'params'   => [
					'type'                 => 'object',
					'description'          => 'Date filters: w1/w2 "", "-1" before, "0" exactly, "1" after; d1/d2 a date "YYYY-MM-DD".',
					'properties'           => ['w1' => ['type' => 'string'], 'd1' => ['type' => 'string'], 'w2' => ['type' => 'string'], 'd2' => ['type' => 'string']],
					'additionalProperties' => false,
				],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id       = (int) ($arguments['id'] ?? 0);
		$db       = $this->db;
		$existing = $id > 0 ? $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__finder_filters'))
			->where($db->quoteName('filter_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadAssoc() : null;

		if ($id > 0 && $existing === null) {
			return ToolResult::error('Nothing was saved. No Smart Search filter with id ' . $id . '.');
		}

		$this->requireCoreAction($actor, $id > 0 ? 'core.edit' : 'core.create', 'com_finder', ($id > 0 ? 'edit' : 'add') . ' Smart Search filters');

		if (array_key_exists('state', $arguments)) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_finder', 'set a filter\'s status');
		}

		if ($id === 0 && trim((string) ($arguments['title'] ?? '')) === '') {
			return ToolResult::error('Nothing was saved. A new filter needs a title.');
		}

		$data = [
			'filter_id' => $id,
			'title'     => (string) ($arguments['title'] ?? $existing['title'] ?? ''),
			'alias'     => (string) ($arguments['alias'] ?? $existing['alias'] ?? ''),
			'state'     => (int) ($arguments['state'] ?? $existing['state'] ?? 1),
			'data'      => array_key_exists('node_ids', $arguments)
				? array_values(array_unique(array_filter(array_map('intval', (array) $arguments['node_ids']))))
				: array_values(array_filter(array_map('intval', explode(',', (string) ($existing['data'] ?? ''))))),
			'params'    => array_merge(json_decode((string) ($existing['params'] ?? '{}'), true) ?: [], (array) ($arguments['params'] ?? [])),
		];

		$result = $this->saveAdminModel($this->getModel('com_finder', 'Filter'), $data);

		if (!$result['ok'] || $result['id'] <= 0) {
			return ToolResult::error('Nothing was saved. Smart Search refused: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		return ToolResult::json(['ok' => true, 'id' => $result['id'], 'nodes' => count($data['data'])]);
	}
}
