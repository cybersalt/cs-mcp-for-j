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
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * System → Content Languages → New / Edit, through com_languages' Language
 * model (it checks the language tag and the URL code, which must be unique).
 */
final class SaveContentLanguageTool extends AbstractTool
{
	use CoreAclTrait;

	private const FIELDS = ['title', 'title_native', 'lang_code', 'sef', 'image', 'published', 'access', 'description', 'metakey', 'metadesc', 'sitename', 'ordering'];

	public function getName(): string { return 'save_content_language'; }

	public function getDescription(): string
	{
		return 'Create (no lang_id) or change a content language: the languages content can be written in, which a '
			. 'multilingual site needs one of per language (with the language pack installed, list_languages). title, '
			. 'title_native, lang_code (e.g. "fr-FR"), sef (URL code, e.g. "fr"), image (flag, e.g. "fr_fr"), published, '
			. 'access, sitename, metakey, metadesc. Only what you pass changes.';
	}

	public function getInputSchema(): array
	{
		$text = ['type' => 'string'];

		return [
			'type'       => 'object',
			'properties' => [
				'lang_id'      => ['type' => 'integer'],
				'title'        => $text,
				'title_native' => $text,
				'lang_code'    => $text,
				'sef'          => $text,
				'image'        => ['type' => 'string', 'description' => 'Flag image name without extension, e.g. "fr_fr".'],
				'published'    => ['type' => 'integer', 'enum' => [1, 0, -2]],
				'access'       => ['type' => 'integer'],
				'description'  => $text,
				'metakey'      => $text,
				'metadesc'     => $text,
				'sitename'     => ['type' => 'string', 'description' => 'Custom site name for this language.'],
				'ordering'     => ['type' => 'integer'],
			],
			'additionalProperties' => false,
		];
	}

	public function getRequiredPermission(): string { return 'write'; }

	protected function run(array $arguments, User $actor): ToolResult
	{
		$this->refuseUnknownArguments($arguments);

		$id = (int) ($arguments['lang_id'] ?? 0);
		$db = $this->db;
		$row = $id > 0 ? $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName('#__languages'))
			->where($db->quoteName('lang_id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadAssoc() : null;

		if ($id > 0 && $row === null) {
			return ToolResult::error('Nothing was saved. No content language with lang_id ' . $id . '.');
		}

		$this->requireCoreAction($actor, $id > 0 ? 'core.edit' : 'core.create', 'com_languages', ($id > 0 ? 'edit' : 'add') . ' content languages');

		if (array_key_exists('published', $arguments)) {
			$this->requireCoreAction($actor, 'core.edit.state', 'com_languages', 'publish content languages');
		}

		$data = ['lang_id' => $id];

		foreach (self::FIELDS as $key) {
			if (array_key_exists($key, $arguments)) {
				$data[$key] = $arguments[$key];
			} elseif ($row !== null) {
				$data[$key] = $row[$key];
			}
		}

		if ($id === 0) {
			foreach (['title', 'title_native', 'lang_code', 'sef'] as $key) {
				if (trim((string) ($data[$key] ?? '')) === '') {
					return ToolResult::error('Nothing was saved. A new content language needs ' . $key . '.');
				}
			}

			$data += ['published' => 1, 'access' => 1, 'image' => '', 'description' => '', 'metakey' => '', 'metadesc' => '', 'sitename' => ''];
		}

		$model = $this->getModel('com_languages', 'Language');

		if (!$model->save($this->csmcpApplyFormTextFilters($model, $data))) {
			return ToolResult::error('Nothing was saved. com_languages refused: ' . strip_tags((string) $model->getError()));
		}

		$saved = $id > 0 ? $id : (int) $model->getState('language.id');

		return ToolResult::json(['ok' => true, 'lang_id' => $saved, 'language' => $db->setQuery($db->getQuery(true)->select('*')
			->from($db->quoteName('#__languages'))->where($db->quoteName('lang_id') . ' = ' . $saved))->loadAssoc()]);
	}
}
