<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Users;

\defined('_JEXEC') or die;

/**
 * User Notes (Users → User Notes) for CoreItemsTrait: every field on the
 * note edit screen (administrator/components/com_users/forms/note.xml).
 * Permissions come from the note's com_users category, as in the admin.
 */
final class UserNoteSpec
{
	public static function get(): array
	{
		return [
			'component'      => 'com_users',
			'model'          => 'Note',
			'table'          => '#__user_notes',
			'noun'           => 'user note',
			'nouns'          => 'user notes',
			'title'          => 'subject',
			'category'       => true,
			'author'         => 'created_user_id',
			'state_column'   => 'state',
			'state_fields'   => ['state', 'publish_up', 'publish_down'],
			'tags'           => null,
			'fields_context' => null,
			'versions'       => false,
			'search'         => ['subject', 'body'],
			'sorts'          => ['id' => 'id', 'subject' => 'subject', 'created' => 'created_time', 'modified' => 'modified_time', 'review_time' => 'review_time'],
			'list_columns'   => ['id', 'user_id', 'subject', 'catid', 'state', 'review_time', 'created_user_id', 'created_time', 'modified_time'],
			'list_filters'   => ['user_id' => ['type' => 'integer', 'description' => 'Only the notes about this user.']],
			'columns'        => [
				'user_id'      => ['type' => 'integer', 'description' => 'The user the note is about. Required on create.'],
				'body'         => ['type' => 'string', 'description' => 'HTML.'],
				'state'        => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => 'Needs Edit State.'],
				'review_time'  => ['type' => 'string', 'description' => 'Review date "YYYY-MM-DD HH:MM:SS" (UTC) or "".'],
				'publish_up'   => ['type' => 'string', 'description' => '"YYYY-MM-DD HH:MM:SS" (UTC) or "". Needs Edit State.'],
				'publish_down' => ['type' => 'string', 'description' => 'As publish_up.'],
			],
			'json'           => [],
			'json_help'      => [],
		];
	}
}
