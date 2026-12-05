<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Templates;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Application\ApplicationHelper;

/**
 * The template editor's "Create Overrides" tab: what can be overridden
 * (com_templates' TemplateModel::getOverridesList()) under a short key, so
 * the AI app names a key and never a server path.
 *
 * Keys: "com_content/article" (component view), "mod_menu" (module),
 * "plg_content_vote" (plugin), "layouts/joomla/content" (layout folder),
 * "layouts/com_content/…" (a component's layouts).
 */
trait TemplateOverridesTrait
{
	/** @return array{0: object, 1: object} The template row and a TemplateModel set to it. */
	private function toTemplate(string $template, int $clientId): array
	{
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)->select($db->quoteName(['extension_id', 'element', 'client_id', 'name']))
			->from($db->quoteName('#__extensions'))->where($db->quoteName('type') . ' = ' . $db->quote('template'))
			->where($db->quoteName('element') . ' = ' . $db->quote($template))->where($db->quoteName('client_id') . ' = ' . $clientId))->loadObject();

		if (!$row) {
			throw new McpException(-32602, 'No ' . ($clientId === 1 ? 'administrator' : 'site') . ' template "' . $template . '" (list_template_styles).');
		}

		$model = $this->getModel('com_templates', 'Template');
		$model->setState('extension.id', (int) $row->extension_id);

		return [$row, $model];
	}

	/** @return array<string, array{kind: string, path: string}> Key => source folder. */
	private function toSources(object $model): array
	{
		$out = [];

		foreach ((array) $model->getOverridesList() as $kind => $groups) {
			foreach ((array) $groups as $group => $items) {
				foreach ((is_array($items) ? $items : [$items]) as $item) {
					$path = base64_decode((string) $item->path);
					$key  = match ($kind) {
						'components' => $group . '/' . $item->name,
						'modules'    => (string) $item->name,
						'plugins'    => 'plg_' . $group . '_' . $item->name,
						default      => 'layouts/' . $group . '/' . $item->name,
					};

					$out[$key] = ['kind' => rtrim($kind, 's'), 'path' => $path];
				}
			}
		}

		ksort($out);

		return $out;
	}

	/** Whether the template already has an override folder for the key: createOverride() writes to html/<key>. */
	private function toHasOverride(object $row, string $key): bool
	{
		return is_dir(ApplicationHelper::getClientInfo((int) $row->client_id)->path . '/templates/' . $row->element . '/html/' . $key);
	}
}
