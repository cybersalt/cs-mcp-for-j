<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Banners;

\defined('_JEXEC') or die;

/**
 * Banners (com_banners) for CoreItemsTrait: every field on the banner edit
 * screen (administrator/components/com_banners/forms/banner.xml). Banners keep
 * their status in `state`, not `published`.
 */
final class BannerSpec
{
	public static function get(): array
	{
		$yesNoDefault = ['type' => 'integer', 'enum' => [-1, 0, 1], 'description' => '-1 use the client\'s setting, 0 no, 1 yes.'];

		return [
			'component'      => 'com_banners',
			'model'          => 'Banner',
			'table'          => '#__banners',
			'noun'           => 'banner',
			'nouns'          => 'banners',
			'title'          => 'name',
			'category'       => true,
			'author'         => 'created_by',
			'state_column'   => 'state',
			'state_fields'   => ['state', 'ordering', 'publish_up', 'publish_down', 'sticky'],
			'tags'           => null,
			'fields_context' => null,
			'versions'       => true,
			'search'         => ['name', 'alias', 'clickurl'],
			'sorts'          => ['id' => 'id', 'name' => 'name', 'ordering' => 'ordering', 'clicks' => 'clicks', 'impressions' => 'impmade', 'created' => 'created'],
			'list_columns'   => ['id', 'name', 'alias', 'type', 'catid', 'cid', 'state', 'sticky', 'language', 'clickurl', 'imptotal', 'impmade', 'clicks', 'purchase_type', 'publish_up', 'publish_down', 'created'],
			'list_filters'   => [
				'cid'      => ['type' => 'integer', 'description' => 'Only this client\'s banners (list_banner_clients).'],
				'language' => ['type' => 'string'],
				'sticky'   => ['type' => 'integer', 'enum' => [0, 1]],
			],
			'columns'        => [
				'alias'             => ['type' => 'string'],
				'type'              => ['type' => 'integer', 'enum' => [0, 1], 'description' => '0 image, 1 custom code.'],
				'custombannercode'  => ['type' => 'string', 'description' => 'For type 1: the banner\'s HTML.'],
				'clickurl'          => ['type' => 'string', 'description' => 'Where a click goes.'],
				'description'       => ['type' => 'string'],
				'state'             => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => 'Needs Edit State.'],
				'sticky'            => ['type' => 'integer', 'enum' => [0, 1], 'description' => 'Pinned. Needs Edit State.'],
				'ordering'          => ['type' => 'integer', 'description' => 'Needs Edit State.'],
				'language'          => ['type' => 'string'],
				'cid'               => ['type' => 'integer', 'description' => 'Client id (list_banner_clients), 0 for none.'],
				'imptotal'          => ['type' => 'integer', 'description' => 'Total impressions bought, 0 unlimited.'],
				'impmade'           => ['type' => 'integer', 'enum' => [0], 'description' => 'Pass 0 to reset the impressions count (the edit screen\'s Reset).'],
				'clicks'            => ['type' => 'integer', 'enum' => [0], 'description' => 'Pass 0 to reset the clicks count.'],
				'purchase_type'     => ['type' => 'integer', 'enum' => [-1, 1, 2, 3, 4, 5], 'description' => '-1 client default, 1 unlimited, 2 yearly, 3 monthly, 4 weekly, 5 daily.'],
				'track_impressions' => $yesNoDefault,
				'track_clicks'      => $yesNoDefault,
				'metakey'           => ['type' => 'string', 'description' => 'Keywords that pick this banner.'],
				'own_prefix'        => ['type' => 'integer', 'enum' => [0, 1]],
				'metakey_prefix'    => ['type' => 'string'],
				'publish_up'        => ['type' => 'string', 'description' => '"YYYY-MM-DD HH:MM:SS" (UTC) or "". Needs Edit State.'],
				'publish_down'      => ['type' => 'string', 'description' => 'As publish_up.'],
				'created_by'        => ['type' => 'integer', 'description' => 'Needs access to Users.'],
				'created_by_alias'  => ['type' => 'string'],
			],
			'json'           => [
				'params' => [
					'imageurl' => ['type' => 'string', 'description' => 'Image path, e.g. "images/banners/sale.jpg".'],
					'width'    => ['type' => 'string'],
					'height'   => ['type' => 'string'],
					'alt'      => ['type' => 'string'],
				],
			],
			'json_help'      => ['params' => 'The image of an image banner.'],
		];
	}
}
