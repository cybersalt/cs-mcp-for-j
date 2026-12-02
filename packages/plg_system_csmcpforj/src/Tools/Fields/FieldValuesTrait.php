<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Fields;

\defined('_JEXEC') or die;

use Joomla\CMS\User\User;
use Joomla\Database\ParameterType;

/**
 * Reads the custom field values stored for one item (#72, 2.16.0). Until then
 * only set_custom_field_value touched #__fields_values, so an AI could write a
 * value but never read it back.
 *
 * Which fields are returned follows Joomla's FieldsModel, the list the edit
 * screen's Fields tabs are built from:
 *   - published fields in a published group (or no group). include_unpublished
 *     also returns unpublished and archived ones; trashed never.
 *   - access: Super Users see every field; anyone else only fields (and field
 *     groups) whose Access level is one of their viewing levels, as on the
 *     edit screen.
 *   - categories: a field assigned to categories applies only when the item's
 *     category, or one of its parents, is one of them. A field that does not
 *     apply is still returned when a value is stored for it (applies: false),
 *     so nothing stored is hidden.
 *
 * Values are the raw stored text, what set_custom_field_value takes: a string
 * (or null when nothing is stored, so the field shows its default_value) for a
 * single-value field, and an array of strings for checkboxes, multiple-select
 * lists, or whenever several rows are stored.
 *
 * Needs $this->db, so it can only be used by an AbstractTool subclass.
 */
trait FieldValuesTrait
{
	/**
	 * @return array{fields: array<int, array<string, mixed>>, hidden_by_access: int}
	 */
	private function itemFieldValues(User $actor, string $context, int $itemId, ?int $catid, bool $includeUnpublished = false): array
	{
		$db     = $this->db;
		$states = $includeUnpublished ? [0, 1, 2] : [1];

		$query = $db->getQuery(true)
			->select([
				$db->quoteName('a.id'), $db->quoteName('a.name'), $db->quoteName('a.title'), $db->quoteName('a.label'),
				$db->quoteName('a.type'), $db->quoteName('a.state'), $db->quoteName('a.access'),
				$db->quoteName('a.default_value'), $db->quoteName('a.fieldparams'), $db->quoteName('a.group_id'),
				$db->quoteName('g.title', 'group_title'), $db->quoteName('g.access', 'group_access'),
			])
			->from($db->quoteName('#__fields', 'a'))
			->leftJoin($db->quoteName('#__fields_groups', 'g') . ' ON ' . $db->quoteName('g.id') . ' = ' . $db->quoteName('a.group_id'))
			->where($db->quoteName('a.context') . ' = :context')
			->whereIn($db->quoteName('a.state'), $states)
			->extendWhere('AND', [
				$db->quoteName('a.group_id') . ' = 0',
				$db->quoteName('g.state') . ' IN (' . implode(',', $states) . ')',
			], 'OR')
			->bind(':context', $context)
			->order($db->quoteName('a.ordering') . ' ASC, ' . $db->quoteName('a.id') . ' ASC');

		$fields = $db->setQuery($query)->loadAssocList() ?: [];

		// Joomla's FieldsModel: the access filter applies to everyone except a
		// Super User in the administrator.
		$hidden = 0;
		if (!$actor->authorise('core.admin')) {
			$levels = array_map('intval', $actor->getAuthorisedViewLevels());
			$fields = array_values(array_filter($fields, static function (array $f) use ($levels, &$hidden): bool {
				$ok = in_array((int) $f['access'], $levels, true)
					&& ((int) $f['group_id'] === 0 || in_array((int) $f['group_access'], $levels, true));
				if (!$ok) {
					$hidden++;
				}
				return $ok;
			}));
		}

		if ($fields === []) {
			return ['fields' => [], 'hidden_by_access' => $hidden];
		}

		$ids = array_map(static fn (array $f): int => (int) $f['id'], $fields);

		// One row per value; a checkboxes field has a row per ticked option.
		// item_id is a varchar column.
		$itemIdText = (string) $itemId;
		$valueRows  = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['field_id', 'value']))
				->from($db->quoteName('#__fields_values'))
				->whereIn($db->quoteName('field_id'), $ids)
				->where($db->quoteName('item_id') . ' = :itemid')
				->bind(':itemid', $itemIdText)
		)->loadAssocList() ?: [];

		$stored = [];
		foreach ($valueRows as $r) {
			$stored[(int) $r['field_id']][] = (string) $r['value'];
		}

		$applies = $this->fieldsApplyingToCategory($ids, $catid);

		$out = [];
		foreach ($fields as $f) {
			$id     = (int) $f['id'];
			$params = json_decode((string) $f['fieldparams'], true);
			$params = is_array($params) ? $params : [];
			$values = $stored[$id] ?? [];

			if (!isset($applies[$id]) && $values === []) {
				continue;
			}

			$multiple = $f['type'] === 'checkboxes'
				|| (in_array($f['type'], ['list', 'sql', 'usergrouplist', 'imagelist'], true) && (string) ($params['multiple'] ?? '') === '1')
				|| count($values) > 1;

			$field = [
				'id'            => $id,
				'name'          => (string) $f['name'],
				'title'         => (string) $f['title'],
				'label'         => (string) $f['label'],
				'type'          => (string) $f['type'],
				'group_id'      => (int) $f['group_id'],
				'group_title'   => $f['group_title'],
				'multiple'      => $multiple,
				'has_value'     => $values !== [],
				'value'         => $multiple ? $values : ($values[0] ?? null),
				'default_value' => (string) $f['default_value'],
				'applies'       => isset($applies[$id]),
			];
			if ($includeUnpublished) {
				$field['state'] = (int) $f['state'];
			}
			$out[] = $field;
		}

		return ['fields' => $out, 'hidden_by_access' => $hidden];
	}

	/**
	 * The fields (of $ids) that apply to an item in $catid: fields with no
	 * category assignment, and fields assigned to the category or one of its
	 * parents. No $catid (users, categories themselves) = every field, as
	 * Joomla skips the category filter then.
	 *
	 * @param  int[]  $ids
	 * @return array<int, true>
	 */
	private function fieldsApplyingToCategory(array $ids, ?int $catid): array
	{
		$db = $this->db;

		$assigned = $db->setQuery(
			$db->getQuery(true)
				->select($db->quoteName(['field_id', 'category_id']))
				->from($db->quoteName('#__fields_categories'))
				->whereIn($db->quoteName('field_id'), $ids)
		)->loadAssocList() ?: [];

		$byField = [];
		foreach ($assigned as $r) {
			$byField[(int) $r['field_id']][] = (int) $r['category_id'];
		}

		$cats = [];
		if ($catid !== null && $catid > 0) {
			// The category and its parents (not the root), by the nested set.
			$cats = array_map('intval', $db->setQuery(
				$db->getQuery(true)
					->select($db->quoteName('p.id'))
					->from($db->quoteName('#__categories', 'c'))
					->innerJoin(
						$db->quoteName('#__categories', 'p') . ' ON ' . $db->quoteName('p.lft') . ' <= ' . $db->quoteName('c.lft')
						. ' AND ' . $db->quoteName('p.rgt') . ' >= ' . $db->quoteName('c.rgt')
					)
					->where($db->quoteName('c.id') . ' = :catid')
					->where($db->quoteName('p.id') . ' > 1')
					->bind(':catid', $catid, ParameterType::INTEGER)
			)->loadColumn() ?: []);
		}

		$out = [];
		foreach ($ids as $id) {
			if ($catid === null || !isset($byField[$id]) || array_intersect($byField[$id], $cats) !== []) {
				$out[$id] = true;
			}
		}

		return $out;
	}
}
