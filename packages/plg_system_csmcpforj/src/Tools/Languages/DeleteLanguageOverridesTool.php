<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Languages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

final class DeleteLanguageOverridesTool extends AbstractTool
{
	use LanguageOverridesTrait;

	public function getName(): string { return 'delete_language_overrides'; }

	public function getDescription(): string
	{
		return 'Remove language overrides (the original texts come back). Pass the constants, for one language and client.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['constants'],
			'properties' => [
				'language'  => ['type' => 'string', 'description' => 'Default en-GB.'],
				'client'    => ['type' => 'string', 'enum' => ['site', 'administrator'], 'description' => 'Default site.'],
				'constants' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 500],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.delete', 'com_languages', 'delete language overrides');

		$client   = $this->loClient($arguments);
		$language = $this->loLanguage($arguments, $client);
		$strings  = $this->loRead($client, $language);
		$wanted   = array_map(static fn ($c): string => strtoupper(trim((string) $c)), (array) $arguments['constants']);
		$found    = array_values(array_intersect($wanted, array_keys($strings)));

		if ($found === []) {
			return ToolResult::error('Nothing was removed. None of those constants is overridden in ' . $language . ' (' . $client . ').');
		}

		$this->loWrite($client, $language, array_diff_key($strings, array_flip($found)));

		return ToolResult::json(['ok' => true, 'removed' => $found] + (count($found) < count($wanted) ? ['not_overridden' => array_values(array_diff($wanted, $found))] : []));
	}
}
