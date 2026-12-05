<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Plugin\System\Csmcpforj\Tools\Languages;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Cybersalt\Plugin\System\Csmcpforj\Tools\CoreAclTrait;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageHelper;

/**
 * System → Language Overrides (#42): the override file of one language for
 * the site or the administrator, read and written with Joomla's own
 * LanguageHelper ini functions, as OverrideModel does.
 */
trait LanguageOverridesTrait
{
	use CoreAclTrait;

	/** Joomla refuses these as constants (OverrideModel::save()). */
	private static array $loReserved = ['YES', 'NO', 'NULL', 'FALSE', 'ON', 'OFF', 'NONE', 'TRUE'];

	private function loClient(array $arguments): string
	{
		$client = (string) ($arguments['client'] ?? 'site');

		if (!in_array($client, ['site', 'administrator'], true)) {
			throw new McpException(-32602, 'client must be "site" or "administrator".');
		}

		return $client;
	}

	/** A language installed for that client. */
	private function loLanguage(array $arguments, string $client): string
	{
		$language = (string) ($arguments['language'] ?? 'en-GB');

		if (!isset(LanguageHelper::getKnownLanguages(\constant('JPATH_' . strtoupper($client)))[$language])) {
			throw new McpException(-32602, '"' . $language . '" is not installed for the ' . $client . ' (list_languages).');
		}

		return $language;
	}

	private function loFile(string $client, string $language): string
	{
		return \constant('JPATH_' . strtoupper($client)) . '/language/overrides/' . $language . '.override.ini';
	}

	/** @return array<string, string> */
	private function loRead(string $client, string $language): array
	{
		$file = $this->loFile($client, $language);

		return is_file($file) ? (array) LanguageHelper::parseIniFile($file) : [];
	}

	private function loWrite(string $client, string $language, array $strings): void
	{
		if (LanguageHelper::saveToIniFile($this->loFile($client, $language), $strings) === false) {
			throw new \RuntimeException('Could not write the ' . $client . ' override file for ' . $language . '.');
		}

		Factory::getCache()->clean('com_languages');
	}
}
