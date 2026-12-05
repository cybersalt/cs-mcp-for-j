<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\MCP;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\Event\RegisterToolsEvent;
use Joomla\Event\DispatcherInterface;

final class ToolRegistry
{
	/** @var array<string, ToolInterface> */
	private array $tools = [];

	/** @var array<int, array{name: string, kept: string, refused: string}> */
	private array $duplicates = [];

	/** @var array<string, PromptInterface> Since 2.17.0; see PromptInterface. */
	private array $prompts = [];

	/**
	 * The first tool registered under a name keeps it. Before 2.15.0 a second
	 * one silently replaced it, so an add-on could hide a core tool (or another
	 * add-on's) without anyone noticing. A refused duplicate is recorded for
	 * the activity log (see duplicates()).
	 */
	public function register(ToolInterface $tool): void
	{
		$name = $tool->getName();

		if (isset($this->tools[$name])) {
			$this->duplicates[] = [
				'name'    => $name,
				'kept'    => get_class($this->tools[$name]),
				'refused' => get_class($tool),
			];
			return;
		}

		$this->tools[$name] = $tool;
	}

	/**
	 * Register an MCP prompt (since 2.17.0). Like tools, the first prompt
	 * registered under a name keeps it.
	 */
	public function registerPrompt(PromptInterface $prompt): void
	{
		$name = $prompt->getName();

		if (isset($this->prompts[$name])) {
			$this->duplicates[] = [
				'name'    => $name,
				'kept'    => get_class($this->prompts[$name]),
				'refused' => get_class($prompt),
			];
			return;
		}

		$this->prompts[$name] = $prompt;
	}

	public function getPrompt(string $name): ?PromptInterface
	{
		return $this->prompts[$name] ?? null;
	}

	/** @return array<string, PromptInterface> */
	public function allPrompts(): array
	{
		return $this->prompts;
	}

	/**
	 * A prompt is available when every tool it relies on is callable under the
	 * same filters as tools/list.
	 */
	public function isPromptAvailable(string $name, array $categories = [], bool $readOnly = false, ?ToolAccess $access = null): bool
	{
		$prompt = $this->getPrompt($name);

		if ($prompt === null) {
			return false;
		}

		foreach ($prompt->getRequiredTools() as $tool) {
			if (!$this->isCallable((string) $tool, $categories, $readOnly, $access)) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Prompts formatted for the MCP prompts/list response, filtered like
	 * describeForMcp().
	 *
	 * @return array<int, array{name: string, title: string, description: string, arguments: array}>
	 */
	public function describePromptsForMcp(array $categories = [], bool $readOnly = false, ?ToolAccess $access = null): array
	{
		$out = [];

		foreach ($this->prompts as $name => $prompt) {
			if (!$this->isPromptAvailable($name, $categories, $readOnly, $access)) {
				continue;
			}

			$out[] = [
				'name'        => $prompt->getName(),
				'title'       => $prompt->getTitle(),
				'description' => $prompt->getDescription(),
				'arguments'   => array_map(static fn (array $a): array => [
					'name'        => (string) $a['name'],
					'description' => (string) ($a['description'] ?? ''),
					'required'    => (bool) ($a['required'] ?? false),
				], $prompt->getArguments()),
			];
		}

		return $out;
	}

	/** @return array<int, array{name: string, kept: string, refused: string}> */
	public function duplicates(): array
	{
		return $this->duplicates;
	}

	/**
	 * Lets every plugin register its tools, one listener at a time, so a broken
	 * add-on costs only its own tools. Used by the MCP endpoint and by Options →
	 * Tool access, which must list the same tools.
	 *
	 * A plain dispatch() runs the listeners in one loop, so a single throw (a
	 * tool class with a parse error, a missing class after a half-finished
	 * update, a constructor that fatals) stops every listener after it. On the
	 * endpoint that once took MCP down for every client (2026-10-19, mcpfree);
	 * on the Options page it dropped later add-ons from the Tool access list
	 * (reported by Brent Cordis, Proclaim discussion #2420).
	 *
	 * If a listener throws, the tools it had already registered are dropped
	 * (half an add-on is worse than none) and $onFailure gets the listener, the
	 * error and the dropped names. The remaining listeners still run.
	 *
	 * @param callable(callable, \Throwable, array<int, string>): void|null $onFailure
	 */
	public function collect(DispatcherInterface $dispatcher, ?callable $onFailure = null): void
	{
		$event = new RegisterToolsEvent($this);

		if (!method_exists($dispatcher, 'getListeners')) {
			$dispatcher->dispatch(RegisterToolsEvent::EVENT_NAME, $event);
			return;
		}

		foreach ($dispatcher->getListeners(RegisterToolsEvent::EVENT_NAME) as $listener) {
			if ($event->isStopped()) {
				break;
			}

			$before        = array_keys($this->tools);
			$promptsBefore = array_keys($this->prompts);

			try {
				$listener($event);
			} catch (\Throwable $e) {
				$added = array_values(array_diff(array_keys($this->tools), $before));

				foreach ($added as $name) {
					$this->remove($name);
				}

				foreach (array_diff(array_keys($this->prompts), $promptsBefore) as $name) {
					unset($this->prompts[$name]);
				}

				if ($onFailure !== null) {
					$onFailure($listener, $e, $added);
				}
			}
		}
	}

	/** Used to drop a failed add-on's partial registrations. */
	public function remove(string $name): void
	{
		unset($this->tools[$name]);
	}

	public function has(string $name): bool
	{
		return isset($this->tools[$name]);
	}

	public function get(string $name): ?ToolInterface
	{
		return $this->tools[$name] ?? null;
	}

	/** @return array<string, ToolInterface> */
	public function all(): array
	{
		return $this->tools;
	}

	/**
	 * Returns tools formatted for the MCP tools/list response.
	 *
	 * Honors two optional server-side filters:
	 *   - $categories: if non-empty, only tools whose getCategory() matches one
	 *     of the given (case-insensitive) values are emitted. Lets MCP clients
	 *     pass `?categories=articles,users` on the endpoint URL to shrink the
	 *     tools/list payload — important for small-context models that choke
	 *     on the full ~95-tool list.
	 *   - $readOnly: if true, only tools whose annotations declare
	 *     readOnlyHint=true are emitted. Backed by the component's
	 *     read_only_mode config switch — lets an operator hand an MCP client a
	 *     "browse but don't mutate" surface for safer exploration.
	 *
	 * Both filters are independent and can apply together (read-only browsing
	 * limited to a category subset).
	 *
	 * Each emitted descriptor includes MCP spec ToolAnnotations under the
	 * `annotations` key so MCP-spec-aware clients can render safety badges
	 * (read-only / destructive / idempotent) on each tool.
	 *
	 * A third, $access, is the tool set the user's groups allow (Options →
	 * Tool access, see ToolAccess); null means no limit.
	 *
	 * A tool may also describe itself further with a public getMcpMeta()
	 * returning the descriptor's `_meta` (e.g. ChatGPT's `openai/fileParams`).
	 * It is optional and checked with method_exists(), so add-ons built
	 * against older cores keep working.
	 *
	 * @param array<int, string> $categories Lowercase domain slugs to keep, or [] for all
	 * @return array<int, array{name: string, description: string, inputSchema: array, annotations?: array}>
	 */
	public function describeForMcp(array $categories = [], bool $readOnly = false, ?ToolAccess $access = null): array
	{
		$categories = array_values(array_filter(array_map(
			static fn($c): string => strtolower(trim((string) $c)),
			$categories
		)));

		$out = [];
		foreach ($this->tools as $tool) {
			if ($categories !== [] && !in_array(strtolower($tool->getCategory()), $categories, true)) {
				continue;
			}

			$annotations = $tool->getMcpAnnotations();

			if ($readOnly && empty($annotations['readOnlyHint'])) {
				continue;
			}

			if ($access !== null && !$access->allows($tool)) {
				continue;
			}

			// Normalise inputSchema so empty `properties` serialises as JSON
			// object `{}` (MCP-spec record) rather than JSON array `[]`.
			// PHP's json_encode on an empty native array emits `[]`; the MCP
			// SDK validators (newer Claude Desktop especially) reject that
			// with "Invalid input: expected record, received array" and drop
			// the whole tools/list response. Casting to stdClass forces
			// object shape. Same treatment for annotations for safety
			// (spec-optional but same shape rule applies). Fix Tim 2026-08-15
			// after Claude Desktop 1.30096 rejected the response with 12 offenders.
			$inputSchema = $tool->getInputSchema();
			if (isset($inputSchema['properties']) && is_array($inputSchema['properties']) && $inputSchema['properties'] === []) {
				$inputSchema['properties'] = new \stdClass();
			}

			$descriptor = [
				'name'        => $tool->getName(),
				'description' => RestrictedTools::describe($tool, $tool->getDescription()),
				'inputSchema' => $inputSchema,
				'annotations' => $annotations,
			];

			$meta = method_exists($tool, 'getMcpMeta') ? $tool->getMcpMeta() : [];
			if (is_array($meta) && $meta !== []) {
				$descriptor['_meta'] = $meta;
			}

			$out[] = $descriptor;
		}

		return $out;
	}

	/**
	 * Returns true if the named tool passes the given filter set — i.e. could
	 * have appeared in `describeForMcp($categories, $readOnly)`. Used by the
	 * Server's tools/call dispatcher so a client can't invoke a tool that the
	 * matching tools/list call wouldn't have shown them.
	 */
	public function isCallable(string $name, array $categories = [], bool $readOnly = false, ?ToolAccess $access = null): bool
	{
		$tool = $this->get($name);
		if ($tool === null) {
			return false;
		}

		$categories = array_values(array_filter(array_map(
			static fn($c): string => strtolower(trim((string) $c)),
			$categories
		)));

		if ($categories !== [] && !in_array(strtolower($tool->getCategory()), $categories, true)) {
			return false;
		}

		if ($readOnly && empty($tool->getMcpAnnotations()['readOnlyHint'])) {
			return false;
		}

		if ($access !== null && !$access->allows($tool)) {
			return false;
		}

		return true;
	}
}
