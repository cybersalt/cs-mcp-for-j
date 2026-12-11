<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\NewsFeeds;

\defined('_JEXEC') or die;

/**
 * News Feeds (com_newsfeeds) for CoreItemsTrait: every field on the news feed
 * edit screen (administrator/components/com_newsfeeds/forms/newsfeed.xml).
 *
 * ⚠️ Joomla's NewsfeedModel::canDelete() checks "com_newsfeed.category.N"
 * (missing "s"), an asset that doesn't exist, so a permanent delete by a user
 * below Super User falls back to the site-wide Delete permission. Ours checks
 * the right asset before the model runs.
 */
final class NewsfeedSpec
{
	public static function get(): array
	{
		$show  = ['type' => 'string', 'enum' => ['inherit', '0', '1']];
		$float = ['type' => 'string', 'enum' => ['inherit', 'right', 'left', 'none']];

		return [
			'component'      => 'com_newsfeeds',
			'model'          => 'Newsfeed',
			'table'          => '#__newsfeeds',
			'noun'           => 'newsfeed',
			'nouns'          => 'newsfeeds',
			'title'          => 'name',
			'category'       => true,
			'author'         => 'created_by',
			'state_fields'   => ['published', 'ordering', 'publish_up', 'publish_down'],
			'tags'           => 'com_newsfeeds.newsfeed',
			'view_levels'    => true,
			'fields_context' => null,
			'versions'       => true,
			'search'         => ['name', 'link', 'alias'],
			'sorts'          => ['id' => 'id', 'name' => 'name', 'ordering' => 'ordering', 'modified' => 'modified', 'created' => 'created'],
			'list_columns'   => ['id', 'name', 'alias', 'link', 'catid', 'published', 'access', 'language', 'numarticles', 'cache_time', 'ordering', 'created', 'modified'],
			'list_filters'   => ['language' => ['type' => 'string', 'description' => 'e.g. "en-GB", or "*".']],
			'columns'        => [
				'link'             => ['type' => 'string', 'description' => 'The feed URL (RSS or Atom). Required on create.'],
				'alias'            => ['type' => 'string', 'description' => 'Made from the name when left out.'],
				'published'        => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => 'Needs Edit State.'],
				'access'           => ['type' => 'integer', 'description' => 'Access level id (list_access_levels).'],
				'language'         => ['type' => 'string'],
				'description'      => ['type' => 'string', 'description' => 'HTML.'],
				'numarticles'      => ['type' => 'integer', 'description' => 'Number of feed items to show.'],
				'cache_time'       => ['type' => 'integer', 'description' => 'Cache time in seconds.'],
				'rtl'              => ['type' => 'integer', 'enum' => [0, 1, 2], 'description' => 'Language direction: 0 site default, 1 left-to-right, 2 right-to-left.'],
				'ordering'         => ['type' => 'integer', 'description' => 'Needs Edit State.'],
				'publish_up'       => ['type' => 'string', 'description' => '"YYYY-MM-DD HH:MM:SS" (UTC) or "". Needs Edit State.'],
				'publish_down'     => ['type' => 'string', 'description' => 'As publish_up.'],
				'metadesc'         => ['type' => 'string'],
				'metakey'          => ['type' => 'string'],
				'created_by'       => ['type' => 'integer', 'description' => 'Needs access to Users.'],
				'created_by_alias' => ['type' => 'string'],
			],
			'json'           => [
				'images'   => [
					'image_first'           => ['type' => 'string'],
					'float_first'           => $float,
					'image_first_alt'       => ['type' => 'string'],
					'image_first_alt_empty' => ['type' => 'string', 'enum' => ['inherit', '0', '1']],
					'image_first_caption'   => ['type' => 'string'],
					'image_second'          => ['type' => 'string'],
					'float_second'          => $float,
					'image_second_alt'      => ['type' => 'string'],
					'image_second_alt_empty' => ['type' => 'string', 'enum' => ['inherit', '0', '1']],
					'image_second_caption'  => ['type' => 'string'],
				],
				'params'   => [
					'show_feed_image'       => $show,
					'show_feed_description' => $show,
					'show_item_description' => $show,
					'feed_character_count'  => ['type' => 'string', 'description' => 'Characters per item, "" for global.'],
					'newsfeed_layout'       => ['type' => 'string'],
					'feed_display_order'    => ['type' => 'string', 'enum' => ['inherit', 'des', 'asc']],
				],
				'metadata' => [
					'robots' => ['type' => 'string', 'enum' => ['inherit', 'index, follow', 'noindex, follow', 'index, nofollow', 'noindex, nofollow']],
					'rights' => ['type' => 'string'],
				],
			],
			'json_help'      => [
				'images'   => 'First and second image, float, alt text and caption.',
				'params'   => 'Display options. "inherit" = use the global setting.',
				'metadata' => 'Robots and Content Rights.',
			],
		];
	}
}
