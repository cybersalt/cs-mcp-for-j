<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;

/**
 * Where MCP for J sends people for help: Options → Support (support_email,
 * support_url), pre-filled with Cybersalt's. An agency that supports its own
 * clients can point both at itself (Tim, 28 Nov 2026). Every "contact support"
 * message and the Support form use these values.
 */
final class SupportDetails
{
	public const DEFAULT_EMAIL = 'support@cybersalt.com';
	public const DEFAULT_URL   = 'https://www.cybersalt.com/services/support-request-form';

	/** @var array<string,mixed>|null Per-request copy of the component's params. */
	private static ?array $params = null;

	/** The support email from Options, or Cybersalt's when it is empty or not an email address. */
	public static function email(): string
	{
		$email = trim((string) (self::params()['support_email'] ?? self::DEFAULT_EMAIL));

		return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : self::DEFAULT_EMAIL;
	}

	/** The support page from Options (http or https only), or Cybersalt's. */
	public static function url(): string
	{
		$url    = trim((string) (self::params()['support_url'] ?? self::DEFAULT_URL));
		$scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

		return filter_var($url, FILTER_VALIDATE_URL) && \in_array($scheme, ['http', 'https'], true) ? $url : self::DEFAULT_URL;
	}

	/** True while support still goes to Cybersalt (the Pro / Community wording is Cybersalt's own). */
	public static function isCybersalt(): bool
	{
		return strcasecmp(self::email(), self::DEFAULT_EMAIL) === 0;
	}

	/**
	 * The params straight from #__extensions, like ProActivationHelper::readPro():
	 * ComponentHelper's copy can lag behind a save in the admin (seen on
	 * mcpfree, 28 Nov 2026: Options saved, Support screen still showed the old
	 * address), so read the committed row.
	 */
	private static function params(): array
	{
		if (self::$params === null) {
			try {
				$db = Factory::getContainer()->get(DatabaseInterface::class);
				$q  = $db->getQuery(true)
					->select($db->quoteName('params'))
					->from($db->quoteName('#__extensions'))
					->where($db->quoteName('type') . ' = ' . $db->quote('component'))
					->where($db->quoteName('element') . ' = ' . $db->quote('com_csmcpforj'));

				self::$params = json_decode((string) $db->setQuery($q)->loadResult(), true) ?: [];
			} catch (\Throwable $e) {
				self::$params = ComponentHelper::getParams('com_csmcpforj')->toArray();
			}
		}

		return self::$params;
	}
}
