<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Contacts;

\defined('_JEXEC') or die;

/**
 * Contacts (com_contact) for CoreItemsTrait: every field on the contact edit
 * screen (administrator/components/com_contact/forms/contact.xml).
 * Permissions are on the category, as ContactController / ContactModel check.
 */
final class ContactSpec
{
	public static function get(): array
	{
		$show = ['type' => 'string', 'enum' => ['inherit', '0', '1']];

		return [
			'component'      => 'com_contact',
			'model'          => 'Contact',
			'table'          => '#__contact_details',
			'noun'           => 'contact',
			'nouns'          => 'contacts',
			'title'          => 'name',
			'category'       => true,
			'author'         => 'created_by',
			'state_fields'   => ['published', 'featured', 'ordering'],
			'tags'           => 'com_contact.contact',
			'fields_context' => 'com_contact.contact',
			'versions'       => true,
			'view_levels'    => true,
			'search'         => ['name', 'email_to', 'con_position', 'alias'],
			'sorts'          => ['id' => 'id', 'name' => 'name', 'ordering' => 'ordering', 'modified' => 'modified', 'created' => 'created'],
			'list_columns'   => ['id', 'name', 'alias', 'con_position', 'email_to', 'telephone', 'catid', 'published', 'featured',
				'access', 'language', 'user_id', 'ordering', 'created', 'modified'],
			'list_filters'   => [
				'featured' => ['type' => 'integer', 'enum' => [0, 1]],
				'language' => ['type' => 'string', 'description' => 'e.g. "en-GB", or "*" for all languages.'],
				'user_id'  => ['type' => 'integer', 'description' => 'Contacts linked to this user.'],
			],
			'columns'        => [
				'alias'            => ['type' => 'string', 'description' => 'Made from the name when left out.'],
				'published'        => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => '1 published (default), 0 unpublished, 2 archived, -2 trashed. Needs Edit State.'],
				'featured'         => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Needs Edit State.'],
				'access'           => ['type' => 'integer', 'description' => 'Access level id (list_access_levels).'],
				'language'         => ['type' => 'string', 'description' => '"*" for all, or a language code such as "en-GB".'],
				'user_id'          => ['type' => 'integer', 'description' => 'Linked user (0 for none).'],
				'con_position'     => ['type' => 'string', 'description' => 'Position (job title).'],
				'email_to'         => ['type' => 'string'],
				'address'          => ['type' => 'string'],
				'suburb'           => ['type' => 'string', 'description' => 'City or suburb.'],
				'state'            => ['type' => 'string', 'description' => 'State or province.'],
				'postcode'         => ['type' => 'string'],
				'country'          => ['type' => 'string'],
				'telephone'        => ['type' => 'string'],
				'mobile'           => ['type' => 'string'],
				'fax'              => ['type' => 'string'],
				'webpage'          => ['type' => 'string'],
				'misc'             => ['type' => 'string', 'description' => 'Miscellaneous information (HTML).'],
				'image'            => ['type' => 'string', 'description' => 'Image path, e.g. "images/staff/jo.jpg".'],
				'sortname1'        => ['type' => 'string'],
				'sortname2'        => ['type' => 'string'],
				'sortname3'        => ['type' => 'string'],
				'ordering'         => ['type' => 'integer', 'description' => 'Needs Edit State.'],
				'publish_up'       => ['type' => 'string', 'description' => 'Start Publishing, "YYYY-MM-DD HH:MM:SS" (UTC), or "" for none.'],
				'publish_down'     => ['type' => 'string', 'description' => 'Finish Publishing, as publish_up.'],
				'metadesc'         => ['type' => 'string'],
				'metakey'          => ['type' => 'string'],
				'created_by'       => ['type' => 'integer', 'description' => 'Created By user id (needs access to Users).'],
				'created_by_alias' => ['type' => 'string'],
			],
			'json'           => [
				'params'   => [
					'show_contact_category'   => ['type' => 'string', 'enum' => ['inherit', 'hide', 'show_no_link', 'show_with_link']],
					'show_contact_list'       => $show,
					'show_tags'               => $show,
					'show_info'               => $show,
					'show_name'               => $show,
					'show_position'           => $show,
					'show_email'              => $show,
					'add_mailto_link'         => $show,
					'show_street_address'     => $show,
					'show_suburb'             => $show,
					'show_state'              => $show,
					'show_postcode'           => $show,
					'show_country'            => $show,
					'show_telephone'          => $show,
					'show_mobile'             => $show,
					'show_fax'                => $show,
					'show_webpage'            => $show,
					'show_image'              => $show,
					'show_misc'               => $show,
					'allow_vcard'             => $show,
					'show_articles'           => $show,
					'articles_display_num'    => ['type' => 'string', 'description' => 'Number of articles, "" for global, "use_contact" etc.'],
					'show_profile'            => $show,
					'show_user_custom_fields' => ['type' => 'string'],
					'contact_layout'          => ['type' => 'string', 'description' => 'Layout, e.g. "_:default", "" for global.'],
					'show_links'              => $show,
					'linka_name'              => ['type' => 'string'], 'linka' => ['type' => 'string'],
					'linkb_name'              => ['type' => 'string'], 'linkb' => ['type' => 'string'],
					'linkc_name'              => ['type' => 'string'], 'linkc' => ['type' => 'string'],
					'linkd_name'              => ['type' => 'string'], 'linkd' => ['type' => 'string'],
					'linke_name'              => ['type' => 'string'], 'linke' => ['type' => 'string'],
					'show_email_form'         => $show,
					'show_email_copy'         => $show,
					'validate_session'        => $show,
					'custom_reply'            => $show,
					'redirect'                => ['type' => 'string', 'description' => 'Contact form redirect URL.'],
				],
				'metadata' => [
					'robots' => ['type' => 'string', 'enum' => ['inherit', 'index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow']],
					'rights' => ['type' => 'string'],
				],
			],
			'json_help'      => [
				'params'   => 'The contact\'s Display, Links and Form options. "inherit" = use the global setting, "0" hide, "1" show.',
				'metadata' => 'Robots and Content Rights.',
			],
		];
	}
}
