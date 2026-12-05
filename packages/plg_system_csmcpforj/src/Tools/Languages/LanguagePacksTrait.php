<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Languages;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;

/**
 * System → Install → Languages: the accredited language packs from Joomla's
 * language update site, read through com_installer's Languages model.
 */
trait LanguagePacksTrait
{
	use CoreAclTrait;

	/** @return array<string, array{element: string, name: string, version: string, detailsurl: string}> */
	private function lpAvailable(): array
	{
		$model = $this->getModel('com_installer', 'Languages');
		$model->setState('list.limit', 0);
		$model->setState('list.start', 0);
		$out = [];

		foreach ((array) $model->getItems() as $item) {
			$out[(string) $item->element] = [
				'element'    => (string) $item->element,
				'name'       => (string) $item->name,
				'version'    => (string) $item->version,
				'detailsurl' => (string) $item->detailsurl,
			];
		}

		return $out;
	}
}
