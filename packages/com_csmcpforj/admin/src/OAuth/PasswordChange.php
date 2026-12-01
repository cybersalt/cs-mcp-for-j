<?php
/**
 * @package     Cybersalt MCP for Joomla
 * @copyright   Copyright (C) 2026 Cybersalt Consulting Ltd.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Cybersalt\Component\Csmcpforj\Administrator\OAuth;

\defined('_JEXEC') or die;

/**
 * Tells whether a user save changed the account's password (#71), so the
 * system plugin can revoke the AI apps connected with it.
 *
 * The plugin keeps the stored hash from onUserBeforeSave (Joomla passes the
 * account as it was in the database) and compares it with the hash in
 * onUserAfterSave. Every way Joomla sets a password goes through User::save():
 * the admin user form, the front-end Edit Profile form, the "Forgot your
 * password?" reset, Joomla's API, MCP for J's update_user and the
 * `user:reset-password` CLI command.
 *
 * A changed hash without a typed password (password_clear) happens with the
 * CLI command, and when Joomla re-hashes a password at sign-in after its
 * hashing settings changed. Access tokens stop working in both cases anyway
 * (their password fingerprint no longer matches), so the apps are revoked in
 * both cases and only the reason in the log differs.
 *
 * No Joomla dependency: tests/pro-params-guard-test.php runs it with plain PHP.
 */
final class PasswordChange
{
	public const REASON_CHANGED = 'the password was changed';
	public const REASON_HASH    = 'the stored password changed (set without the user form, e.g. the user:reset-password CLI command, or re-hashed at sign-in)';

	/**
	 * Why the apps must go, or null when the password didn't change.
	 *
	 * @param  string|null         $oldHash The hash before the save; null when unknown (new account).
	 * @param  array<string,mixed> $saved   The account as onUserAfterSave passes it.
	 */
	public static function reason(?string $oldHash, array $saved): ?string
	{
		$newHash = (string) ($saved['password'] ?? '');

		if ($oldHash === null || $oldHash === '' || $newHash === '' || hash_equals($oldHash, $newHash)) {
			return null;
		}

		return (string) ($saved['password_clear'] ?? '') !== '' ? self::REASON_CHANGED : self::REASON_HASH;
	}
}
