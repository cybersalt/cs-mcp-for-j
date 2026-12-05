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
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Component\Finder\Administrator\Indexer\Indexer;

/**
 * The admin's Index button, done the way Joomla's own `finder:index` command
 * does it (FinderIndexCommand): onStartIndex, onBeforeIndex, then one
 * onBuildIndex per batch, all in this request (the indexer keeps its state in
 * memory). Unchanged items are skipped by checksum, so a second run after a
 * time-out goes quickly through what is done. A purge saves the static
 * filters' taxonomy by name and restores them after, as the command does.
 */
final class IndexSmartSearchTool extends AbstractTool
{
	use SmartSearchTrait;

	public function getName(): string { return 'index_smart_search'; }

	public function getDescription(): string
	{
		return 'Build the Smart Search index (the Index button): "index" (default) adds new and changed content, '
			. '"purge_and_index" clears the index first and rebuilds it (filters are kept), "purge" only clears it. Runs '
			. 'for up to max_seconds (default 60); if it stops early, run it again and it continues quickly. Needs Edit '
			. 'State on Smart Search; purging needs Delete.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'mode'        => ['type' => 'string', 'enum' => ['index', 'purge_and_index', 'purge']],
				'max_seconds' => ['type' => 'integer', 'minimum' => 5, 'maximum' => 300],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$mode = (string) ($arguments['mode'] ?? 'index');
		$this->requireCoreAction($actor, 'core.edit.state', 'com_finder', 'build the Smart Search index');

		if ($mode !== 'index') {
			$this->requireCoreAction($actor, 'core.delete', 'com_finder', 'purge the Smart Search index');
		}

		$started = microtime(true);
		$budget  = (int) ($arguments['max_seconds'] ?? 60);
		$filters = $mode === 'index' ? [] : $this->saveFilters();

		if ($mode !== 'index' && !$this->getModel('com_finder', 'Index')->purge()) {
			return ToolResult::error('Smart Search refused to purge the index.');
		}

		if ($mode === 'purge') {
			return ToolResult::json(['ok' => true, 'mode' => $mode, 'indexed_items' => 0]);
		}

		$app = Factory::getApplication();
		$app->set('caching', 0);

		if (\function_exists('set_time_limit')) {
			@set_time_limit($budget + 30);
		}

		Indexer::resetState();
		PluginHelper::importPlugin('system');
		PluginHelper::importPlugin('finder');

		$this->failed = [];
		$this->fire('onStartIndex');
		$state = Indexer::getState();
		$this->fire('onBeforeIndex');

		$total   = (int) $state->totalItems;
		$batches = max(1, (int) ceil($total / max(1, (int) $state->batchSize)));
		$done    = 0;

		for ($i = 0; $i < $batches; $i++) {
			if (microtime(true) - $started > $budget) {
				break;
			}

			$state->batchOffset = 0;
			$this->fire('onBuildIndex');
			$done++;
		}

		Indexer::resetState();

		if ($filters !== []) {
			$this->restoreFilters($filters);
		}

		$db       = $this->db;
		$finished = $done >= $batches;

		return ToolResult::json([
			'ok'            => true,
			'mode'          => $mode,
			'finished'      => $finished,
			'batches'       => $done . ' of ' . $batches,
			'items_to_check' => $total,
			'indexed_items' => (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__finder_links')))->loadResult(),
			'seconds'       => sprintf('%.1f', microtime(true) - $started),
			'note'          => $finished ? null : 'Stopped at max_seconds. Run index_smart_search again ("index") to finish; done items are skipped.',
			'skipped_plugins' => array_values($this->failed),
		]);
	}

	/** @var array<int, array{plugin: string, error: string}> Listeners that threw, by object id; skipped from then on. */
	private array $failed = [];

	/**
	 * One event, one listener at a time. The admin indexer and the CLI fire it
	 * in one go, so a single broken Smart Search plugin (on mcpfree, one that
	 * selects an "access" column its table doesn't have) stops the whole index
	 * for every content type. Here that plugin is skipped and named, and the
	 * others still index.
	 */
	private function fire(string $name): void
	{
		$dispatcher = Factory::getApplication()->getDispatcher();
		$event      = new \Joomla\Event\Event($name, []);

		foreach ($dispatcher->getListeners($name) as $listener) {
			$key = spl_object_id(is_array($listener) ? $listener[0] : $listener);

			if (isset($this->failed[$key])) {
				continue;
			}

			try {
				$listener($event);
			} catch (\Throwable $e) {
				$this->failed[$key] = ['plugin' => $this->pluginOf($e, $listener), 'error' => $this->exceptionTextForClient($e, Factory::getApplication()->getIdentity() ?? new \Joomla\CMS\User\User())];
			}
		}
	}

	/**
	 * "plg_finder_content", plus the plugin the error came from when it is
	 * another one: a Smart Search plugin runs content plugins on each item, so
	 * a content plugin's error stops the Smart Search plugin that called it.
	 */
	private function pluginOf(\Throwable $e, callable $listener): string
	{
		$skipped = 'unknown';
		$object  = is_array($listener) ? $listener[0] : $listener;

		if (is_object($object) && preg_match('/^Joomla\\\\Plugin\\\\(\w+)\\\\(\w+)\\\\/', get_class($object), $m)) {
			$skipped = 'plg_' . strtolower($m[1]) . '_' . strtolower($m[2]);
		} elseif (is_object($object) && !$object instanceof \Closure) {
			$skipped = get_class($object);
		}

		foreach (array_merge([['file' => $e->getFile()]], $e->getTrace()) as $frame) {
			if (preg_match('#/plugins/([^/]+)/([^/]+)/#', str_replace('\\', '/', (string) ($frame['file'] ?? '')), $m)) {
				$cause = 'plg_' . $m[1] . '_' . $m[2];

				return $cause === $skipped || $skipped === 'unknown' ? $cause : $skipped . ' (stopped by ' . $cause . ')';
			}
		}

		return $skipped;
	}

	/** Static filters' taxonomy nodes by title + parent title (ids change on a purge). */
	private function saveFilters(): array
	{
		$db  = $this->db;
		$out = [];

		foreach ($db->setQuery($db->getQuery(true)->select($db->quoteName(['filter_id', 'data']))->from($db->quoteName('#__finder_filters')))->loadObjectList() as $filter) {
			$ids = array_filter(array_map('intval', explode(',', (string) $filter->data)));

			if ($ids === []) {
				continue;
			}

			$out[(int) $filter->filter_id] = $db->setQuery(
				$db->getQuery(true)->select([$db->quoteName('t.title'), $db->quoteName('p.title', 'parent')])
					->from($db->quoteName('#__finder_taxonomy', 't'))
					->join('LEFT', $db->quoteName('#__finder_taxonomy', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('t.parent_id'))
					->whereIn($db->quoteName('t.id'), $ids)
			)->loadAssocList();
		}

		return $out;
	}

	private function restoreFilters(array $filters): void
	{
		$db = $this->db;

		foreach ($filters as $filterId => $nodes) {
			$ids = [];

			foreach ($nodes as $node) {
				$query = $db->getQuery(true)->select($db->quoteName('t.id'))
					->from($db->quoteName('#__finder_taxonomy', 't'))
					->join('LEFT', $db->quoteName('#__finder_taxonomy', 'p') . ' ON ' . $db->quoteName('p.id') . ' = ' . $db->quoteName('t.parent_id'))
					->where($db->quoteName('t.title') . ' = ' . $db->quote($node['title']))
					->where($db->quoteName('p.title') . ' = ' . $db->quote((string) $node['parent']));
				$id = (int) $db->setQuery($query, 0, 1)->loadResult();

				if ($id > 0) {
					$ids[] = $id;
				}
			}

			$data = implode(',', $ids);
			$db->setQuery($db->getQuery(true)->update($db->quoteName('#__finder_filters'))
				->set($db->quoteName('data') . ' = ' . $db->quote($data))
				->where($db->quoteName('filter_id') . ' = ' . (int) $filterId))->execute();
		}
	}
}
