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
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Requests → New, as RequestController saves it: status pending, then the
 * action log entry and the email asking the person to confirm.
 */
final class CreatePrivacyRequestTool extends AbstractTool
{
	use PrivacyTrait;

	public function getName(): string { return 'create_privacy_request'; }

	public function getDescription(): string
	{
		return 'Record a privacy request for someone (Requests → New): "export" (a copy of their data) or "remove" (delete '
			. 'it). Joomla emails the person a link to confirm; it becomes confirmed when they do. Refused if that email '
			. 'already has an open request of the same type. Ask the user first: it sends an email.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'                 => 'object',
			'required'             => ['email', 'request_type'],
			'properties'           => ['email' => ['type' => 'string'], 'request_type' => ['type' => 'string', 'enum' => ['export', 'remove']]],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requirePrivacyScreen($actor, 'create privacy requests');
		$this->requireCoreAction($actor, 'core.create', 'com_privacy', 'create privacy requests');

		$email = trim((string) $arguments['email']);
		$type  = (string) $arguments['request_type'];

		if (!MailHelper::isEmailAddress($email)) {
			return ToolResult::error('Nothing was saved. "' . $email . '" is not an email address.');
		}

		$db   = $this->db;
		$open = (int) $db->setQuery($db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__privacy_requests'))
			->where($db->quoteName('email') . ' = :email')->where($db->quoteName('request_type') . ' = :type')
			->whereIn($db->quoteName('status'), [0, 1], ParameterType::INTEGER)
			->bind(':email', $email)->bind(':type', $type))->loadResult();

		if ($open > 0) {
			return ToolResult::error('Nothing was saved. ' . $email . ' already has an open ' . $type . ' request.');
		}

		$model  = $this->getModel('com_privacy', 'Request');
		$result = $this->saveAdminModel($model, ['id' => 0, 'email' => $email, 'request_type' => $type, 'status' => 0]);

		if ($result['id'] <= 0) {
			return ToolResult::error('Nothing was saved. com_privacy refused: ' . ($result['error'] !== '' ? strip_tags($result['error']) : 'unknown reason'));
		}

		$model->logRequestCreated($result['id']);
		$emailed = (bool) $model->notifyUserAdminCreatedRequest($result['id']);

		return ToolResult::json(['ok' => true, 'id' => $result['id'], 'emailed' => $emailed, 'request' => $this->prRequest($result['id'])]);
	}
}
