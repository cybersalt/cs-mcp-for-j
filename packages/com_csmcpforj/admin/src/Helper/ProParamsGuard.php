<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Keeps the account-link values (pro_*) out of reach of an Options save.
 *
 * Only ProActivationHelper writes them, straight to #__extensions, after
 * cybersalt.com answered. The Options screen shows some of them read-only,
 * but "readonly" is only an attribute in the browser: anyone who may save
 * MCP for J's Options (core.options, not only Super Users) could post their
 * own values and, for example, count as the person who linked the account
 * (pro_linked_by, #62 rules) or put a javascript: address behind the
 * Dashboard's Renew button. The com_config API, and set_component_params,
 * save the same way.
 *
 * So whenever com_csmcpforj's extension row is saved through Joomla
 * (onExtensionBeforeSave), every managed key is put back to the value stored
 * in the database, whatever was posted. That also stops a normal Options save
 * from dropping the values that have no field in config.xml
 * (pro_last_verified, pro_entitled_elements, pro_access_reason, ...), which
 * came back only on the next verify before.
 *
 * merge() has no Joomla dependency, so tests/pro-params-guard-test.php runs
 * it with plain PHP.
 */
final class ProParamsGuard
{
	public const COMPONENT = 'com_csmcpforj';

	/**
	 * pro_* keys that are ordinary settings the site's admin chooses in
	 * Options, so a save may change them.
	 */
	public const SETTINGS = ['pro_recheck_seconds'];

	/** True for a key only ProActivationHelper may write. */
	public static function isManagedKey(string $key): bool
	{
		return str_starts_with($key, 'pro_') && !\in_array($key, self::SETTINGS, true);
	}

	/**
	 * The params to store: what was posted, with every managed key taken from
	 * $stored instead (a managed key that isn't stored is removed).
	 *
	 * @param  array<string,mixed> $posted
	 * @param  array<string,mixed> $stored
	 * @return array<string,mixed>
	 */
	public static function merge(array $posted, array $stored): array
	{
		foreach (array_keys($posted) as $key) {
			if (self::isManagedKey((string) $key)) {
				unset($posted[$key]);
			}
		}

		foreach ($stored as $key => $value) {
			if (self::isManagedKey((string) $key)) {
				$posted[$key] = $value;
			}
		}

		return $posted;
	}

	/**
	 * Apply merge() to an Extension table that is about to be stored. Does
	 * nothing for any other extension. Returns the managed keys whose posted
	 * value was different from the stored one (for the log).
	 *
	 * @return string[]
	 */
	public static function protectTable(object $table): array
	{
		if ((string) ($table->type ?? '') !== 'component' || (string) ($table->element ?? '') !== self::COMPONENT) {
			return [];
		}

		$posted = $table->params ?? '';
		$posted = \is_array($posted) ? $posted : (json_decode((string) $posted, true) ?: []);
		$stored = self::storedParams();
		$merged = self::merge($posted, $stored);

		$table->params = json_encode((object) $merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		return self::attempted($posted, $stored);
	}

	/**
	 * The managed keys that were posted with a value other than the stored one.
	 * The read-only fields on the Options screen post the stored value back, so
	 * a normal save lists nothing; the comparison ignores what the form's
	 * filters change (tags, spacing, line endings).
	 *
	 * @param  array<string,mixed> $posted
	 * @param  array<string,mixed> $stored
	 * @return string[]
	 */
	public static function attempted(array $posted, array $stored): array
	{
		$changed = [];

		foreach ($posted as $key => $value) {
			if (self::isManagedKey((string) $key) && self::text($value) !== self::text($stored[$key] ?? '')) {
				$changed[] = (string) $key;
			}
		}

		return $changed;
	}

	private static function text(mixed $value): string
	{
		$text = \is_scalar($value) || $value === null ? (string) $value : (string) json_encode($value);
		$text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

		return trim((string) preg_replace('/\s+/u', ' ', $text));
	}

	/**
	 * The component's params straight from the database (ComponentHelper's
	 * copy can be stale within a request, see ProActivationHelper::readPro()).
	 *
	 * @return array<string,mixed>
	 */
	private static function storedParams(): array
	{
		$db = Factory::getContainer()->get(DatabaseInterface::class);
		$q  = $db->getQuery(true)
			->select($db->quoteName('params'))
			->from($db->quoteName('#__extensions'))
			->where($db->quoteName('type') . ' = ' . $db->quote('component'))
			->where($db->quoteName('element') . ' = ' . $db->quote(self::COMPONENT));

		return json_decode((string) ($db->setQuery($q)->loadResult() ?? ''), true) ?: [];
	}
}
