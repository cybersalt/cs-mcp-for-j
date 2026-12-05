<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\MCP;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;

/**
 * An MCP prompt: a ready-made conversation starter that MCP clients can offer
 * the user (Claude Desktop shows them in its "+" menu, Claude Code as slash
 * commands). Since 2.17.0.
 *
 * Add-ons register prompts on the same registry they register tools on, in
 * their onCsMcpRegisterTools listener:
 *
 *     if (method_exists($registry, 'registerPrompt')) {
 *         $registry->registerPrompt(new MyPrompt());
 *     }
 *
 * The method_exists() check keeps the add-on working on cores before 2.17.0,
 * which have no prompts. A prompt carries only text: the work is still done by
 * tools, with all their permission checks. A prompt is listed only when every
 * tool in getRequiredTools() is available in the session (category filter,
 * read-only mode, Tool access), so nobody is offered a prompt they cannot
 * finish.
 */
interface PromptInterface
{
	/** Unique name, snake_case, like a tool name. */
	public function getName(): string;

	/** Short human title for the client's menu, e.g. "Create a quiz for an article". */
	public function getTitle(): string;

	public function getDescription(): string;

	/**
	 * The prompt's arguments. MCP passes every argument value as a string.
	 *
	 * @return array<int, array{name: string, description: string, required: bool}>
	 */
	public function getArguments(): array;

	/**
	 * Tool names the prompt relies on. The prompt is hidden when any of them is
	 * not available to the session.
	 *
	 * @return array<int, string>
	 */
	public function getRequiredTools(): array;

	/**
	 * The messages that start the conversation. Arguments are already checked
	 * (required ones present, every value a string).
	 *
	 * @param array<string, string> $arguments
	 * @return array<int, array{role: string, content: array{type: string, text: string}}>
	 */
	public function getMessages(array $arguments, User $actor): array;
}
