<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Users;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Joomla\CMS\Access\Access;
use Joomla\CMS\User\User;

/**
 * Users → Mass Mail Users through com_users' Mail model (the com_users
 * massmail mail template, its subject prefix and body suffix). The model
 * reads the form from the request, so the arguments are put there.
 *
 * Restricted (#10 tier, "Send mass mail"): a sent email can't be called
 * back. Without confirm: true it only counts the recipients.
 */
final class SendMassMailTool extends AbstractTool
{
	use UsersAclTrait;

	public function getName(): string { return 'send_mass_mail'; }

	public function getDescription(): string
	{
		return 'Email every user, or every user in a group (Users → Mass Mail Users): subject, message, group_id (0 = all '
			. 'users), recurse (include child groups), html, bcc (recipients can\'t see each other; default true), '
			. 'include_blocked. Without confirm: true it only counts the recipients. Show the user the text and the count '
			. 'first: a sent email can\'t be called back. Restricted: works only while a Super User has switched on "Send '
			. 'mass mail" in MCP for J → Options → Restricted tools.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['subject', 'message'],
			'properties' => [
				'subject'         => ['type' => 'string', 'maxLength' => 300],
				'message'         => ['type' => 'string'],
				'group_id'        => ['type' => 'integer', 'description' => '0 = all users (default).'],
				'recurse'         => ['type' => 'boolean', 'description' => 'Also the group\'s child groups.'],
				'html'            => ['type' => 'boolean', 'description' => 'Send as HTML (default plain text).'],
				'bcc'             => ['type' => 'boolean', 'description' => 'Default true.'],
				'include_blocked' => ['type' => 'boolean'],
				'confirm'         => ['type' => 'boolean', 'description' => 'true sends it.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	public function requiresPrivilege(): ?string { return 'mass_mail'; }

	public function getMcpAnnotations(): array
	{
		return ['readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false, 'openWorldHint' => true];
	}

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireUsersRight($actor, 'core.manage', 'mass mail');

		$app     = $this->app();
		$mailOff = (int) $app->get('massmailoff', 0) === 1 || (int) $app->get('mailonline', 1) === 0;
		$group = (int) ($arguments['group_id'] ?? 0);
		$data  = [
			'subject'  => trim((string) $arguments['subject']),
			'message'  => (string) $arguments['message'],
			'group'    => $group,
			'recurse'  => !empty($arguments['recurse']) ? 1 : 0,
			'mode'     => !empty($arguments['html']) ? 1 : 0,
			'bcc'      => ($arguments['bcc'] ?? true) ? 1 : 0,
			'disabled' => !empty($arguments['include_blocked']) ? 1 : 0,
		];

		if ($data['subject'] === '' || trim(strip_tags($data['message'])) === '') {
			return ToolResult::error('Nothing was sent. Give a subject and a message.');
		}

		$recipients = $this->recipientCount($actor, $data);

		if (($arguments['confirm'] ?? null) !== true) {
			return ToolResult::json(['dry_run' => true, 'recipients' => $recipients, 'bcc' => (bool) $data['bcc'],
				'note' => 'Nothing was sent. Show the user the text and this count, then pass confirm: true to send.']
				+ ($mailOff ? ['mail_switched_off' => 'Mass Mail or sending mail is switched off in Global Configuration → Server/Mail, so sending would be refused.'] : []));
		}

		if ($mailOff) {
			return ToolResult::error('Nothing was sent. Mass Mail or sending mail is switched off in Global Configuration → Server/Mail.');
		}

		if ($recipients === 0) {
			return ToolResult::error('Nothing was sent. No users match (you are never included).');
		}

		$app->getInput()->post->set('jform', $data);
		$app->getMessageQueue(true);

		$model = $this->getModel('com_users', 'Mail');
		$ok    = (bool) $model->send();

		$app->getInput()->post->set('jform', []);
		$messages = array_values(array_filter(array_map(static fn (array $m): string => trim(strip_tags((string) $m['message'])), $app->getMessageQueue(true))));

		if (!$ok) {
			return ToolResult::error('Not sent: ' . ((string) $model->getError() ?: implode(' ', $messages) ?: 'unknown reason'));
		}

		return ToolResult::json(['ok' => true, 'recipients' => $recipients] + ($messages !== [] ? ['messages' => $messages] : []));
	}

	/** The same recipients as MailModel::send(): the group (or everyone) minus the sender, blocked users unless asked. */
	private function recipientCount(User $actor, array $data): int
	{
		$db    = $this->db;
		$query = $db->getQuery(true)->select('COUNT(*)')->from($db->quoteName('#__users'))->where($db->quoteName('id') . ' != ' . (int) $actor->id);

		if ($data['group'] !== 0) {
			$ids = array_map('intval', Access::getUsersByGroup($data['group'], (bool) $data['recurse']));

			if ($ids === []) {
				return 0;
			}

			$query->where($db->quoteName('id') . ' IN (' . implode(',', $ids) . ')');
		}

		if ($data['disabled'] === 0) {
			$query->where($db->quoteName('block') . ' = 0');
		}

		return (int) $db->setQuery($query)->loadResult();
	}
}
