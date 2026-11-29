<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\Helper;

\defined('_JEXEC') or die;

use Cybersalt\Component\Csmcpforj\Administrator\MCP\McpException;
use Joomla\CMS\Language\Text;
use Joomla\CMS\User\User;

final class PermissionHelper
{
	public const COMPONENT     = 'com_csmcpforj';
	public const ACTION_USE    = 'csmcpforj.use';
	public const ACTION_WRITE  = 'csmcpforj.write';

	/** Read-only / list operations. */
	public static function requireUse(User $user): void
	{
		self::requireAny($user, [self::ACTION_USE, 'core.manage', 'core.admin']);
	}

	/** Mutating operations. */
	public static function requireWrite(User $user): void
	{
		self::requireAny($user, [self::ACTION_WRITE, 'core.manage', 'core.admin']);
	}

	/**
	 * Joomla 5.4.11 and 6.2.1 added Access Web Services (core.api): the API
	 * dispatcher refuses any non-public route unless the user has it on the
	 * component, with a 403 before MCP for J runs (#63).
	 */
	public static function joomlaChecksApiAccess(): bool
	{
		return version_compare(JVERSION, '6.2.1', '>=')
			|| (version_compare(JVERSION, '5.4.11', '>=') && version_compare(JVERSION, '6.0', '<'));
	}

	/** Access Web Services on MCP for J, where this Joomla version asks for it. */
	public static function hasApiAccess(User $user): bool
	{
		return !self::joomlaChecksApiAccess() || $user->authorise('core.api', self::COMPONENT);
	}

	private static function requireAny(User $user, array $actions): void
	{
		if ($user->guest) {
			throw new McpException(-32001, Text::_('COM_CSMCPFORJ_ERROR_AUTH_REQUIRED'));
		}

		foreach ($actions as $action) {
			if ($user->authorise($action, self::COMPONENT)) {
				return;
			}
		}

		throw new McpException(-32002, Text::_('COM_CSMCPFORJ_ERROR_FORBIDDEN'));
	}
}
