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
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;
use Joomla\Component\Postinstall\Administrator\Helper\PostinstallHelper;
use Joomla\Database\ParameterType;

/**
 * System → Post-installation Messages, as text. Like the admin, a message
 * whose condition says it no longer applies is left out (or marked, with
 * include_not_applicable).
 */
final class ListPostinstallMessagesTool extends AbstractTool
{
	use CoreAclTrait;

	private const STATES = [1 => 'shown', 2 => 'read', 0 => 'hidden'];

	public function getName(): string { return 'list_postinstall_messages'; }

	public function getDescription(): string
	{
		return 'System → Post-installation Messages: the notices Joomla and extensions leave after an install or update '
			. '(e.g. "Two-factor authentication is available", "Statistics plugin"), as plain text, with their status '
			. '(shown, read, hidden) and whether they offer an action button. Default: Joomla\'s own; extension_id for '
			. 'another extension\'s, and "extensions" in the answer lists which have messages.';
	}

	public function getInputSchema(): array
	{
		return [
			'type'       => 'object',
			'properties' => [
				'extension_id'           => ['type' => 'integer', 'description' => 'Default: Joomla (files_joomla).'],
				'status'                 => ['type' => 'string', 'enum' => ['shown', 'read', 'hidden', 'all'], 'description' => 'Default: shown and read, as in the admin.'],
				'include_not_applicable' => ['type' => 'boolean', 'description' => 'Also list messages whose condition says they no longer apply.'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'use'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);
		$this->requireCoreAction($actor, 'core.manage', 'com_postinstall', 'see post-installation messages');

		$db    = $this->db;
		$model = $this->getModel('com_postinstall', 'Messages');
		$eid   = isset($arguments['extension_id']) ? (int) $arguments['extension_id'] : (int) $model->getJoomlaFilesExtensionId();

		$query = $db->getQuery(true)->select('*')->from($db->quoteName('#__postinstall_messages'))
			->where($db->quoteName('extension_id') . ' = :eid')->bind(':eid', $eid, ParameterType::INTEGER)
			->order($db->quoteName('postinstall_message_id') . ' DESC');

		$status = (string) ($arguments['status'] ?? '');

		if ($status === '' ) {
			$query->whereIn($db->quoteName('enabled'), [1, 2]);
		} elseif ($status !== 'all') {
			$query->where($db->quoteName('enabled') . ' = ' . (int) array_search($status, self::STATES, true));
		}

		$helper = new PostinstallHelper();
		$lang   = Factory::getApplication()->getLanguage();
		$lang->load('com_postinstall', JPATH_ADMINISTRATOR);
		$out    = [];

		foreach ($db->setQuery($query)->loadObjectList() as $item) {
			$applies = true;

			if (!empty($item->condition_file) && !empty($item->condition_method)) {
				$file = $helper->parsePath($item->condition_file);

				if (is_file($file)) {
					require_once $file;
					$applies = (bool) \call_user_func($item->condition_method);
				}
			}

			if (!$applies && empty($arguments['include_not_applicable'])) {
				continue;
			}

			if (!empty($item->language_extension)) {
				$lang->load($item->language_extension, (int) $item->language_client_id === 0 ? JPATH_SITE : JPATH_ADMINISTRATOR);
			}

			$out[] = [
				'id'           => (int) $item->postinstall_message_id,
				'title'        => $this->plain(Text::_($item->title_key)),
				'description'  => $this->plain(Text::_($item->description_key)),
				'type'         => (string) $item->type,
				'action_label' => $item->type === 'action' && $item->action_key !== '' ? $this->plain(Text::_($item->action_key)) : null,
				'status'       => self::STATES[(int) $item->enabled] ?? (string) $item->enabled,
				'applies'      => $applies,
				'since'        => (string) $item->version_introduced,
			];
		}

		$extensions = $db->setQuery(
			$db->getQuery(true)
				->select([$db->quoteName('m.extension_id'), $db->quoteName('e.name'), 'COUNT(*) AS ' . $db->quoteName('messages')])
				->from($db->quoteName('#__postinstall_messages', 'm'))
				->join('LEFT', $db->quoteName('#__extensions', 'e') . ' ON ' . $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('m.extension_id'))
				->group([$db->quoteName('m.extension_id'), $db->quoteName('e.name')])
		)->loadAssocList();

		return ToolResult::json(['extension_id' => $eid, 'count' => count($out), 'messages' => $out, 'extensions' => $extensions]);
	}

	private function plain(string $html): string
	{
		return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
	}
}
