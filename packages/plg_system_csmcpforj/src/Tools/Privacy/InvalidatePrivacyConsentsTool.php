<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Privacy;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\User\User;

/**
 * Consents → Invalidate / Invalidate All Consents (e.g. after the privacy
 * policy changed, so everyone is asked again), through ConsentsModel.
 */
final class InvalidatePrivacyConsentsTool extends AbstractTool
{
	use PrivacyTrait;

	public function getName(): string { return 'invalidate_privacy_consents'; }

	public function getDescription(): string
	{
		return 'Invalidate privacy consents: some ("ids"), or every valid consent for a subject ("subject", e.g. after the '
			. 'privacy policy changed, so users are asked to agree again). Cannot be undone.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'ids'     => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 1000],
				'subject' => ['type' => 'string'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => true, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		if (isset($arguments['ids']) === isset($arguments['subject'])) {
			return ToolResult::error('Nothing was changed. Pass ids or subject.');
		}

		$this->requirePrivacyScreen($actor, 'invalidate consents');
		$this->requireCoreAction($actor, 'core.edit.state', 'com_privacy', 'invalidate consents');

		$model = $this->getModel('com_privacy', 'Consents');

		if (isset($arguments['subject'])) {
			$ok = $model->invalidateAll((string) $arguments['subject']);
		} else {
			$ids = array_values(array_filter(array_map('intval', (array) $arguments['ids']), static fn (int $id): bool => $id > 0));
			$ok  = $ids !== [] && $model->invalidate($ids);
		}

		return $ok
			? ToolResult::json(['ok' => true] + (isset($arguments['subject']) ? ['subject' => $arguments['subject']] : ['ids' => $arguments['ids']]))
			: ToolResult::error('Nothing was changed: ' . strip_tags((string) $model->getError()));
	}
}
