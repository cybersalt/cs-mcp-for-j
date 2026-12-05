<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\MCP;

\defined('_JEXEC') or die;

/**
 * The three tools of the compact list (#75, since 2.17.0; see ToolListMode).
 *
 *   - find_tools:     search this site's tools for this user, or get a tool's
 *                     full description and arguments; also sent in the lean list
 *   - run_read_tool:  run a read-only tool found that way
 *   - run_write_tool: run a tool that changes the site
 *
 * They are not registered tools: they never show in Tool access and can't be
 * taken by an add-on. Server answers them before looking in the registry, in
 * every list size, so an app that kept an older list still works. The tool a
 * run_* call names goes through Server::callTool() with every usual check.
 */
final class CompactTools
{
	public const FIND      = 'find_tools';
	public const RUN_READ  = 'run_read_tool';
	public const RUN_WRITE = 'run_write_tool';

	public const NAMES = [self::FIND, self::RUN_READ, self::RUN_WRITE];

	private const DEFAULT_LIMIT = 10;
	private const MAX_LIMIT     = 30;

	/** Words that say nothing about which tool is wanted. */
	private const STOPWORDS = ['a', 'an', 'the', 'to', 'of', 'for', 'in', 'on', 'and', 'or', 'my', 'me', 'i', 'all', 'with',
		'from', 'by', 'is', 'it', 'this', 'that', 'some', 'any', 'joomla', 'site', 'website', 'please', 'how', 'do', 'can', 'tool'];

	/** Everyday words → the verbs tool names use. Matched with a lower score. */
	private const SYNONYMS = [
		'show'   => ['list', 'get'],
		'find'   => ['list', 'get', 'search'],
		'see'    => ['list', 'get'],
		'read'   => ['get', 'list'],
		'view'   => ['get', 'list'],
		'change' => ['update', 'set'],
		'edit'   => ['update', 'set'],
		'modify' => ['update', 'set'],
		'remove' => ['delete'],
		'trash'  => ['delete', 'state'],
		'add'    => ['create'],
		'new'    => ['create'],
		'make'   => ['create'],
		'turn'   => ['enable', 'disable', 'set'],
		'switch' => ['enable', 'disable', 'set'],
	];

	/**
	 * Descriptors for tools/list. run_write_tool is left out when the session
	 * may only read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function descriptors(bool $compact, bool $readOnly): array
	{
		$find = [
			'name'        => self::FIND,
			'description' => $compact
				? 'This site\'s tools are not listed one by one: look them up here first. Describe the job in "query" '
					. '(e.g. "redirect old address", "unpublish article") to get the best matching tools with their full '
					. 'description and arguments, then run one with run_read_tool or run_write_tool (each result says which). '
					. 'Call it with no arguments for the list of areas; "area" lists every tool in one area; "names" gets '
					. 'tools by exact name.'
				: 'Get a tool\'s full description and arguments (the list shortens them), or search the tools by job. '
					. '"names": exact tool names. "query": describe the job. "area": every tool in one area. '
					. 'No arguments: the list of areas.',
			'inputSchema' => [
				'type'                 => 'object',
				'properties'           => [
					'query' => ['type' => 'string', 'description' => 'What you want to do, in a few words.'],
					'area'  => ['type' => 'string', 'description' => 'An area name from the list of areas.'],
					'names' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Exact tool names.'],
					'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => self::MAX_LIMIT,
						'description' => 'Most tools to return for a query (default ' . self::DEFAULT_LIMIT . ').'],
				],
				'additionalProperties' => false,
			],
			'annotations' => ['title' => 'Find tools', 'readOnlyHint' => true, 'destructiveHint' => false,
				'idempotentHint' => true, 'openWorldHint' => false],
		];

		if (!$compact) {
			return [$find];
		}

		$runSchema = [
			'type'                 => 'object',
			'properties'           => [
				'name'      => ['type' => 'string', 'description' => 'The tool\'s exact name, from find_tools.'],
				'arguments' => ['type' => 'object', 'description' => 'The tool\'s arguments, as find_tools describes them.',
					'additionalProperties' => true],
			],
			'required'             => ['name'],
			'additionalProperties' => false,
		];

		$out = [$find, [
			'name'        => self::RUN_READ,
			'description' => 'Run a read-only tool found with find_tools (one whose result says run_with: run_read_tool). '
				. 'It cannot change the site.',
			'inputSchema' => $runSchema,
			'annotations' => ['title' => 'Run a read-only tool', 'readOnlyHint' => true, 'destructiveHint' => false,
				'idempotentHint' => true, 'openWorldHint' => false],
		]];

		if (!$readOnly) {
			$out[] = [
				'name'        => self::RUN_WRITE,
				'description' => 'Run a tool found with find_tools that changes the site (run_with: run_write_tool). '
					. 'Ask the user before you do, as for any change.',
				'inputSchema' => $runSchema,
				'annotations' => ['title' => 'Run a tool that changes the site', 'readOnlyHint' => false,
					'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false],
			];
		}

		return $out;
	}

	/**
	 * find_tools. $available is the full descriptor list after every filter
	 * (ToolRegistry::describeForMcp()), so a user only finds what they could
	 * call. $categories maps each tool name to its area.
	 *
	 * @param array<int, array<string, mixed>> $available
	 * @param array<string, string>            $categories
	 */
	public static function find(array $arguments, array $available, array $categories, bool $compact): ToolResult
	{
		$unknown = array_diff(array_keys($arguments), ['query', 'area', 'names', 'limit']);

		if ($unknown !== []) {
			return ToolResult::error(self::FIND . ' has no argument named ' . implode(', ', $unknown)
				. '. Use query, area, names or limit.');
		}

		$byName = [];

		foreach ($available as $tool) {
			$byName[(string) $tool['name']] = $tool;
		}

		$limit = max(1, min(self::MAX_LIMIT, (int) ($arguments['limit'] ?? self::DEFAULT_LIMIT)));

		if (isset($arguments['names'])) {
			$names = is_array($arguments['names']) ? array_map('strval', $arguments['names']) : [(string) $arguments['names']];
			$found = [];
			$missing = [];

			foreach (array_slice($names, 0, self::MAX_LIMIT) as $name) {
				if (isset($byName[$name])) {
					$found[] = self::detail($byName[$name], $categories, $compact);
				} else {
					$missing[] = $name;
				}
			}

			return ToolResult::json(['tools' => $found] + ($missing === [] ? [] : [
				'not_available' => $missing,
				'note'          => 'These names are not tools you can use on this site. Search with "query" instead.',
			]));
		}

		$area = strtolower(trim((string) ($arguments['area'] ?? '')));

		if ($area !== '') {
			$list = [];

			foreach ($byName as $name => $tool) {
				if (($categories[$name] ?? '') === $area) {
					$list[] = ['name' => $name, 'summary' => ToolListMode::firstSentence((string) $tool['description'], 160)]
						+ ($compact ? ['run_with' => self::runWith($tool)] : []);
				}
			}

			if ($list === []) {
				return ToolResult::error('No tools in an area called "' . $area . '". Call ' . self::FIND
					. ' with no arguments for the list of areas.');
			}

			return ToolResult::json(['area' => $area, 'count' => count($list), 'tools' => $list,
				'next' => 'Get a tool\'s arguments with ' . self::FIND . ' {"names": [...]}.']);
		}

		$query = trim((string) ($arguments['query'] ?? ''));

		if ($query === '') {
			return ToolResult::json(['areas' => self::areas($byName, $categories), 'tool_count' => count($byName),
				'next' => 'Search with ' . self::FIND . ' {"query": "..."}, or list one area with {"area": "..."}.']);
		}

		$scored = [];

		foreach ($byName as $name => $tool) {
			$score = self::score($query, $name, $categories[$name] ?? '', (string) $tool['description']);

			if ($score > 0) {
				$scored[$name] = $score;
			}
		}

		arsort($scored);
		$tools = [];

		foreach (array_slice(array_keys($scored), 0, $limit) as $name) {
			$tools[] = self::detail($byName[$name], $categories, $compact);
		}

		if ($tools === []) {
			return ToolResult::json(['tools' => [], 'note' => 'Nothing matched "' . mb_substr($query, 0, 100)
				. '". Try other words, or pick an area.', 'areas' => self::areas($byName, $categories)]);
		}

		return ToolResult::json(['matches' => count($scored), 'tools' => $tools]);
	}

	/**
	 * Score a tool against the query words: a word in the tool's name counts
	 * most, then its area, then its description. Plurals match singulars.
	 */
	public static function score(string $query, string $name, string $category, string $description): int
	{
		$words = self::words($query);

		if ($words === []) {
			return 0;
		}

		$nameWords = self::words(str_replace('_', ' ', $name));
		$areaWords = self::words(str_replace('_', ' ', $category));
		$descWords = array_flip(self::words($description));
		$score     = 0;
		$hits      = 0;

		foreach ($words as $word) {
			$best = 0;

			// "+" keeps a numeric word ("404") as its own key; array_merge would renumber it.
			foreach ([$word => 1.0] + array_fill_keys(self::SYNONYMS[$word] ?? [], 0.5) as $term => $weight) {
				$term   = (string) $term;
				$points = match (true) {
					in_array($term, $nameWords, true)                => 10,
					in_array($term, $areaWords, true)                => 6,
					strlen($term) >= 4 && str_contains($name, $term) => 5,
					isset($descWords[$term])                          => 2,
					default                                           => 0,
				};
				$best = max($best, (int) round($points * $weight));
			}

			$score += $best;
			$hits  += $best > 0 ? 1 : 0;
		}

		// A tool that matches more of the words beats one that matches one word well.
		return $hits === 0 ? 0 : $score + 4 * $hits;
	}

	/** @return array<int, string> Lowercase words, stopwords dropped, plurals made singular. */
	private static function words(string $text): array
	{
		$out = [];

		foreach (preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text)) ?: [] as $word) {
			if ($word === '' || in_array($word, self::STOPWORDS, true)) {
				continue;
			}

			if (mb_strlen($word) > 3) {
				$word = (string) preg_replace('/(?<=[^s])s$/u', '', (string) preg_replace('/ies$/u', 'y', $word));
			}

			$out[] = $word;
		}

		return array_values(array_unique($out));
	}

	private static function detail(array $tool, array $categories, bool $compact): array
	{
		$out = [
			'name'        => $tool['name'],
			'area'        => $categories[$tool['name']] ?? '',
			'description' => $tool['description'],
			'inputSchema' => $tool['inputSchema'],
			'read_only'   => !empty($tool['annotations']['readOnlyHint']),
		];

		if (!empty($tool['annotations']['destructiveHint'])) {
			$out['destructive'] = true;
		}

		if ($compact) {
			$out['run_with'] = self::runWith($tool);
		}

		return $out;
	}

	private static function runWith(array $tool): string
	{
		return !empty($tool['annotations']['readOnlyHint']) ? self::RUN_READ : self::RUN_WRITE;
	}

	/** @return array<int, array{area: string, tools: int, examples: array<int, string>}> */
	private static function areas(array $byName, array $categories): array
	{
		$areas = [];

		foreach (array_keys($byName) as $name) {
			$area = $categories[$name] ?? 'general';
			$areas[$area][] = $name;
		}

		ksort($areas);
		$out = [];

		foreach ($areas as $area => $names) {
			$out[] = ['area' => $area, 'tools' => count($names), 'examples' => array_slice($names, 0, 3)];
		}

		return $out;
	}
}
