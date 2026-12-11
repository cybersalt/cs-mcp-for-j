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
use Joomla\Component\Privacy\Administrator\Helper\PrivacyHelper;

/**
 * The buttons on a privacy request, through com_privacy's models:
 *   export        → the person's data as XML (Export Data)
 *   email_export  → the same, emailed to them (Email Data Export)
 *   remove        → delete their data through the Privacy plugins (Delete Data)
 *   complete      → mark it done; invalidate → mark it invalid
 * Export and remove need a confirmed request, as in the admin.
 */
final class ProcessPrivacyRequestTool extends AbstractTool
{
	use PrivacyTrait;

	private const MAX_XML = 200000;

	public function getName(): string { return 'process_privacy_request'; }

	public function getDescription(): string
	{
		return 'Act on a privacy request: "export" returns the person\'s data as XML, "email_export" emails it to them, '
			. '"remove" deletes their data (account, profile, consents, … as the Privacy plugins define; cannot be undone; '
			. 'pass confirm: true), "complete" marks the request done, "invalidate" marks it invalid. export and remove '
			. 'only work once the person has confirmed the request. Ask the user before email_export, remove and complete.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['id', 'action'],
			'properties' => [
				'id'      => ['type' => 'integer'],
				'action'  => ['type' => 'string', 'enum' => ['export', 'email_export', 'remove', 'complete', 'invalidate']],
				'confirm' => ['type' => 'boolean', 'description' => 'Needed for remove.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => false];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id      = $this->requirePositiveInt($arguments, 'id');
		$action  = (string) $arguments['action'];
		$request = $this->prRequest($id);

		if ($request === null) {
			return ToolResult::error('No privacy request with id ' . $id . '.');
		}

		$this->requirePrivacyScreen($actor, $action . ' privacy requests');
		$this->requireCoreAction($actor, $action === 'remove' ? 'core.delete' : 'core.edit', 'com_privacy', $action . ' privacy requests');

		switch ($action) {
			case 'export':
				$model = $this->getModel('com_privacy', 'Export');
				$data  = $model->collectDataForExportRequest($id);

				if ($data === false) {
					return ToolResult::error('Nothing was exported: ' . strip_tags((string) $model->getError()));
				}

				// collectDataForExportRequest() writes the action log entry itself.
				$xml = PrivacyHelper::renderDataAsXml($data);

				return ToolResult::json(['ok' => true, 'id' => $id, 'bytes' => strlen($xml), 'truncated' => strlen($xml) > self::MAX_XML,
					'xml' => substr($xml, 0, self::MAX_XML)]);

			case 'email_export':
				$model = $this->getModel('com_privacy', 'Export');

				return $model->emailDataExport($id)
					? ToolResult::json(['ok' => true, 'id' => $id, 'emailed_to' => $request['email']])
					: ToolResult::error('Nothing was sent: ' . strip_tags((string) $model->getError()));

			case 'remove':
				if (($arguments['confirm'] ?? null) !== true) {
					return ToolResult::error('Nothing was removed. Removing a person\'s data cannot be undone: pass confirm: true.');
				}

				$model = $this->getModel('com_privacy', 'Remove');

				return $model->removeDataForRequest($id)
					? ToolResult::json(['ok' => true, 'id' => $id, 'removed_for' => $request['email']])
					: ToolResult::error('Nothing was removed: ' . strip_tags((string) $model->getError()));

			default:
				if (in_array((int) $request['status'], [2, -1], true)) {
					return ToolResult::error('Request ' . $id . ' is already ' . $request['status_name'] . '.');
				}

				$model  = $this->getModel('com_privacy', 'Request');
				$result = $this->saveAdminModel($model, ['id' => $id, 'status' => $action === 'complete' ? 2 : -1]);

				if (!$result['ok']) {
					return ToolResult::error('Nothing was changed: ' . strip_tags($result['error']));
				}

				$action === 'complete' ? $model->logRequestCompleted($id) : $model->logRequestInvalidated($id);

				return ToolResult::json(['ok' => true, 'request' => $this->prRequest($id)]);
		}
	}
}
