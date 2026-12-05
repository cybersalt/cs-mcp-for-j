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
 * Banner clients (com_banners) for CoreItemsTrait (forms/client.xml). Clients
 * have no category, so permissions are on com_banners.
 */
final class BannerClientSpec
{
	public static function get(): array
	{
		$yesNoDefault = ['type' => 'integer', 'enum' => [-1, 0, 1], 'description' => '-1 use the Banners Options, 0 no, 1 yes.'];

		return [
			'component'      => 'com_banners',
			'model'          => 'Client',
			'table'          => '#__banner_clients',
			'noun'           => 'client',
			'nouns'          => 'clients',
			'title'          => 'name',
			'category'       => false,
			'author'         => null,
			'state_column'   => 'state',
			'state_fields'   => ['state'],
			'tags'           => null,
			'fields_context' => null,
			'versions'       => true,
			'search'         => ['name', 'contact', 'email'],
			'sorts'          => ['id' => 'id', 'name' => 'name'],
			'list_columns'   => ['id', 'name', 'contact', 'email', 'state', 'purchase_type', 'track_impressions', 'track_clicks'],
			'columns'        => [
				'contact'           => ['type' => 'string', 'description' => 'Contact name. Required by the form.'],
				'email'             => ['type' => 'string', 'description' => 'Contact email. Required by the form.'],
				'state'             => ['type' => 'integer', 'enum' => [1, 0, 2, -2], 'description' => 'Needs Edit State.'],
				'purchase_type'     => ['type' => 'integer', 'enum' => [-1, 1, 2, 3, 4, 5], 'description' => '-1 Banners Options default, 1 unlimited, 2 yearly, 3 monthly, 4 weekly, 5 daily.'],
				'track_impressions' => $yesNoDefault,
				'track_clicks'      => $yesNoDefault,
				'metakey'           => ['type' => 'string'],
				'own_prefix'        => ['type' => 'integer', 'enum' => [0, 1]],
				'metakey_prefix'    => ['type' => 'string'],
				'extrainfo'         => ['type' => 'string', 'description' => 'Additional information.'],
			],
			'json'           => [],
		];
	}
}
