<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\GuidedTours;

\defined('_JEXEC') or die;

use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Database\ParameterType;

/**
 * System → Guided Tours (com_guidedtours): admin walkthroughs made of steps
 * that point at parts of a screen. Joomla's own tours store language keys
 * as their text; those are shown translated.
 */
trait GuidedToursTrait
{
	use CoreAclTrait;

	private function gtRow(string $table, int $id): ?array
	{
		$db  = $this->db;
		$row = $db->setQuery($db->getQuery(true)->select('*')->from($db->quoteName($table))
			->where($db->quoteName('id') . ' = :id')->bind(':id', $id, ParameterType::INTEGER))->loadAssoc();

		return is_array($row) ? $row : null;
	}

	private function gtText(?string $text): string
	{
		static $loaded = false;

		if (!$loaded) {
			Factory::getApplication()->getLanguage()->load('com_guidedtours', JPATH_ADMINISTRATOR);
			$loaded = true;
		}

		$text = (string) $text;

		return preg_match('/^[A-Z0-9_]+$/', $text) ? Text::_($text) : $text;
	}

	/** Joomla's own tours keep their text in per-tour language files (by uid). */
	private function gtLoadTourLanguage(?string $uid, bool $steps = false): void
	{
		if ((string) $uid !== '') {
			\Joomla\Component\Guidedtours\Administrator\Helper\GuidedtoursHelper::loadTranslationFiles((string) $uid, $steps);
		}
	}

	private function gtTourOut(array $row): array
	{
		$this->gtLoadTourLanguage($row['uid'] ?? null);
		$row['title_text']       = $this->gtText($row['title']);
		$row['description_text'] = $this->gtText($row['description']);
		$row['extensions']       = json_decode((string) $row['extensions'], true) ?: [];

		return $row;
	}
}
