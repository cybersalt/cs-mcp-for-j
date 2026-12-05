<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\PostInstall;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\AbstractTool;
use Cybersalt\Component\Csmcpforj\Administrator\MCP\ToolResult;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;
use Joomla\Component\Postinstall\Administrator\Helper\PostinstallHelper;
use Joomla\Database\ParameterType;

/**
 * The Post-installation Messages buttons: Hide, mark read (archive), show
 * again, Hide all / Reset all for an extension, and the action button a
 * message may offer. The action runs the message's own callback, as the
 * admin's button does (MessageController::action); it can change the site
 * (enable a plugin, say), so it is Super User only.
 */
final class SetPostinstallMessageStateTool extends AbstractTool
{
	use CoreAclTrait;

	public function getName(): string { return 'set_postinstall_message_state'; }

	public function getDescription(): string
	{
		return 'Change post-installation messages: "hide", "read" (mark as read) or "show" one message (id), or for '
			. 'every message of an extension (extension_id) "hide_all" / "reset_all" (show them all again). "run_action" '
			. 'presses a message\'s action button (Super Users only; it can change the site, e.g. enable a plugin) and '
			. 'then hides the message, as the admin does.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'required'   => ['action'],
			'properties' => [
				'action'       => ['type' => 'string', 'enum' => ['hide', 'read', 'show', 'hide_all', 'reset_all', 'run_action']],
				'id'           => ['type' => 'integer', 'description' => 'The message, for hide / read / show / run_action.'],
				'extension_id' => ['type' => 'integer', 'description' => 'For hide_all / reset_all. Default: Joomla.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_postinstall', 'change post-installation messages');

		$action = (string) $arguments['action'];
		$model  = $this->getModel('com_postinstall', 'Messages');

		if ($action === 'hide_all' || $action === 'reset_all') {
			$eid = isset($arguments['extension_id']) ? (int) $arguments['extension_id'] : (int) $model->getJoomlaFilesExtensionId();
			$action === 'hide_all' ? $model->hideMessages($eid) : $model->resetMessages($eid);

			return ToolResult::json(['ok' => true, 'action' => $action, 'extension_id' => $eid]);
		}

		$id = $this->requirePositiveInt($arguments, 'id');
		$db = $this->db;
		$item = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__postinstall_messages'))
			->where($db->quoteName('postinstall_message_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadObject();

		if (!$item) {
			return ToolResult::error('No post-installation message with id ' . $id . '.');
		}

		if ($action === 'run_action') {
			if (!$actor->authorise('core.admin')) {
				return ToolResult::error('Nothing was done. Running a message\'s action is for Super Users.');
			}

			if ($item->type !== 'action' || empty($item->action_file) || empty($item->action)) {
				return ToolResult::error('Nothing was done. Message ' . $id . ' has no action button.');
			}

			$file = (new PostinstallHelper())->parsePath($item->action_file);

			if (!is_file($file)) {
				return ToolResult::error('Nothing was done. The message\'s action file is missing.');
			}

			require_once $file;
			\call_user_func($item->action);
			$model->unpublishMessage($id);

			return ToolResult::json(['ok' => true, 'action' => 'run_action', 'id' => $id, 'note' => 'The action ran and the message is hidden.']);
		}

		match ($action) {
			'hide'  => $model->unpublishMessage($id),
			'read'  => $model->archiveMessage($id),
			default => $model->republishMessage($id),
		};

		return ToolResult::json(['ok' => true, 'action' => $action, 'id' => $id]);
	}
}
