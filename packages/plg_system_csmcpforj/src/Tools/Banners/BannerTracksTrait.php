<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Banners;

\defined('_JEXEC') or die;

use Joomla\Database\DatabaseQuery;
use Joomla\Database\ParameterType;

/**
 * The Banners → Tracks screen: impressions and clicks per banner per hour, in
 * #__banner_tracks (track_type 1 = impressions, 2 = clicks). Rows are only
 * written for banners or clients with tracking on.
 */
trait BannerTracksTrait
{
	/** Values bound into the tracks query (see tracksQuery()). */
	private array $trackBinds = [];

	private function tracksFilterSchema(): array
	{
		return [
			'banner_id' => ['type' => 'integer'],
			'client_id' => ['type' => 'integer'],
			'catid'     => ['type' => 'integer', 'description' => 'Banner category.'],
			'type'      => ['type' => 'string', 'enum' => ['impressions', 'clicks']],
			'date_from' => ['type' => 'string', 'description' => '"YYYY-MM-DD" or "YYYY-MM-DD HH:MM:SS" (UTC), inclusive.'],
			'date_to'   => ['type' => 'string', 'description' => 'As date_from, inclusive.'],
		];
	}

	/** The base query with every filter applied, aliased t (tracks) and b (banners). */
	private function tracksQuery(array $arguments): DatabaseQuery
	{
		$db    = $this->db;
		$query = $db->getQuery(true)
			->from($db->quoteName('#__banner_tracks', 't'))
			->join('LEFT', $db->quoteName('#__banners', 'b') . ' ON ' . $db->quoteName('b.id') . ' = ' . $db->quoteName('t.banner_id'));

		// bind() keeps a reference, so each bound value needs its own slot;
		// they live on the object because the query outlives this method.
		$this->trackBinds = [];

		foreach (['banner_id' => 't.banner_id', 'client_id' => 'b.cid', 'catid' => 'b.catid'] as $key => $column) {
			if (isset($arguments[$key])) {
				$this->trackBinds[$key] = (int) $arguments[$key];
				$query->where($db->quoteName($column) . ' = :' . $key)->bind(':' . $key, $this->trackBinds[$key], ParameterType::INTEGER);
			}
		}

		if (isset($arguments['type'])) {
			$this->trackBinds['ttype'] = $arguments['type'] === 'clicks' ? 2 : 1;
			$query->where($db->quoteName('t.track_type') . ' = :ttype')->bind(':ttype', $this->trackBinds['ttype'], ParameterType::INTEGER);
		}

		foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $op) {
			if (!isset($arguments[$key])) {
				continue;
			}

			$date = trim((string) $arguments[$key]);

			if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $date)) {
				throw new \InvalidArgumentException($key . ' must look like "YYYY-MM-DD" or "YYYY-MM-DD HH:MM:SS".');
			}

			if (strlen($date) === 10) {
				$date .= $key === 'date_to' ? ' 23:59:59' : ' 00:00:00';
			}

			$this->trackBinds[$key] = $date;
			$query->where($db->quoteName('t.track_date') . ' ' . $op . ' :' . $key)->bind(':' . $key, $this->trackBinds[$key]);
		}

		return $query;
	}
}
