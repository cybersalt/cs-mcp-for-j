<?php

/**
 * Offline tests for two security rules (no Joomla needed):
 *
 *  1. ProParamsGuard: an Options save can't change the pro_* account-link
 *     values, and doesn't drop the ones with no field in config.xml.
 *  2. PasswordChange (#71): a user save that changed the password revokes the
 *     AI apps; a save that didn't, doesn't.
 *  3. config.xml has no hidden pro_* field (a hidden field is postable).
 *
 * Run: php tests/pro-params-guard-test.php
 */

declare(strict_types=1);

define('_JEXEC', 1);

$admin = dirname(__DIR__) . '/packages/com_csmcpforj/admin';

require $admin . '/src/Helper/ProParamsGuard.php';
require $admin . '/src/OAuth/PasswordChange.php';

use Cybersalt\Component\Csmcpforj\Administrator\Helper\ProParamsGuard;
use Cybersalt\Component\Csmcpforj\Administrator\OAuth\PasswordChange;

$fail = 0;
$pass = 0;

$check = static function (string $name, bool $ok) use (&$fail, &$pass): void {
	if ($ok) {
		$pass++;

		return;
	}

	$fail++;
	fwrite(STDERR, "FAIL: $name\n");
};

// --- ProParamsGuard::isManagedKey -------------------------------------------
$check('pro_status is managed', ProParamsGuard::isManagedKey('pro_status'));
$check('pro_linked_by is managed', ProParamsGuard::isManagedKey('pro_linked_by'));
$check('pro_entitled_elements is managed', ProParamsGuard::isManagedKey('pro_entitled_elements'));
$check('pro_recheck_seconds is a setting', !ProParamsGuard::isManagedKey('pro_recheck_seconds'));
$check('catalog_show_pro_unavailable is a setting', !ProParamsGuard::isManagedKey('catalog_show_pro_unavailable'));
$check('oauth_enabled is a setting', !ProParamsGuard::isManagedKey('oauth_enabled'));

// --- ProParamsGuard::merge ----------------------------------------------------
$stored = [
	'read_only'             => '0',
	'pro_recheck_seconds'   => '86400',
	'pro_installation_id'   => '20261201_example.com_abc123',
	'pro_email'             => 'buyer@example.com',
	'pro_email_hash'        => hash('sha256', 'buyer@example.com'),
	'pro_status'            => 'lapsed',
	'pro_renewal_url'       => 'https://www.cybersalt.com/renew',
	'pro_linked_by'         => '42',
	'pro_linked_at'         => '2026-11-28 18:00:00',
	'pro_entitled_elements' => '["csmcpforj4seo"]',
	'pro_last_verified'     => '1796000000',
	'pro_has_paid'          => '1',
	'pro_access_reason'     => 'expired',
];

// A normal save: the form posts the settings it has + the read-only fields.
$normal = [
	'read_only'           => '1',
	'pro_recheck_seconds' => '3600',
	'pro_installation_id' => $stored['pro_installation_id'],
	'pro_email'           => $stored['pro_email'],
	'pro_email_hash'      => $stored['pro_email_hash'],
	'pro_status'          => 'lapsed',
	'pro_renewal_url'     => $stored['pro_renewal_url'],
];
$out = ProParamsGuard::merge($normal, $stored);
$check('normal save: setting changed', $out['read_only'] === '1');
$check('normal save: pro_recheck_seconds changed', $out['pro_recheck_seconds'] === '3600');
$check('normal save: linked_by kept (no field)', ($out['pro_linked_by'] ?? null) === '42');
$check('normal save: linked_at kept (no field)', ($out['pro_linked_at'] ?? null) === '2026-11-28 18:00:00');
$check('normal save: entitled_elements kept (no field)', ($out['pro_entitled_elements'] ?? null) === '["csmcpforj4seo"]');
$check('normal save: last_verified kept', ($out['pro_last_verified'] ?? null) === '1796000000');
$check('normal save: has_paid + access_reason kept', ($out['pro_has_paid'] ?? null) === '1' && ($out['pro_access_reason'] ?? null) === 'expired');
$check('normal save: nothing reported', ProParamsGuard::attempted($normal, $stored) === []);

// Read-only fields after the form's filters (tags stripped, CRLF, spaces).
$filtered = ['pro_status' => " lapsed\r\n", 'pro_email' => 'buyer@example.com'];
$check('filtered echo of stored values: nothing reported', ProParamsGuard::attempted($filtered, $stored) === []);

// A crafted POST.
$forged = [
	'read_only'             => '0',
	'pro_status'            => 'active',
	'pro_linked_by'         => '7',
	'pro_renewal_url'       => 'javascript:alert(document.cookie)',
	'pro_entitled_elements' => '["csmcpforj4seo","csmcpforjrst"]',
	'pro_email_hash'        => 'f00',
	'pro_new_key'           => 'x',
];
$out = ProParamsGuard::merge($forged, $stored);
$check('forged: status kept', $out['pro_status'] === 'lapsed');
$check('forged: linked_by kept', $out['pro_linked_by'] === '42');
$check('forged: renewal_url kept', $out['pro_renewal_url'] === 'https://www.cybersalt.com/renew');
$check('forged: entitled kept', $out['pro_entitled_elements'] === '["csmcpforj4seo"]');
$check('forged: email_hash kept', $out['pro_email_hash'] === $stored['pro_email_hash']);
$check('forged: unknown pro_ key dropped', !array_key_exists('pro_new_key', $out));
$check('forged: setting still saved', $out['read_only'] === '0');
$attempted = ProParamsGuard::attempted($forged, $stored);
sort($attempted);
$check('forged: attempted keys reported', $attempted === ['pro_email_hash', 'pro_entitled_elements', 'pro_linked_by', 'pro_new_key', 'pro_renewal_url', 'pro_status']);

// Site never linked: nothing stored, a forged link must not stick.
$out = ProParamsGuard::merge(['pro_status' => 'active', 'pro_email_hash' => 'x', 'pro_installation_id' => 'y'], ['read_only' => '0']);
$check('unlinked site: forged link removed', !isset($out['pro_status']) && !isset($out['pro_email_hash']) && !isset($out['pro_installation_id']));

// protectTable() leaves other extensions alone (no database call for them).
$other = (object) ['type' => 'component', 'element' => 'com_content', 'params' => '{"pro_status":"x"}'];
$check('other component untouched', ProParamsGuard::protectTable($other) === [] && $other->params === '{"pro_status":"x"}');
$plugin = (object) ['type' => 'plugin', 'element' => 'com_csmcpforj', 'params' => '{}'];
$check('non-component row untouched', ProParamsGuard::protectTable($plugin) === [] && $plugin->params === '{}');

// --- PasswordChange::reason (#71) ---------------------------------------------
$old = '$2y$10$abcdefghijklmnopqrstuuJ0Zx9cH2qv7uYkJq3d2b5cE8f1g2h3i';
$new = '$2y$10$zyxwvutsrqponmlkjihgfeQ1Ww9cH2qv7uYkJq3d2b5cE8f1g2h3i';
$check('same hash: no revoke', PasswordChange::reason($old, ['password' => $old, 'password_clear' => '']) === null);
$check('new user (no old hash): no revoke', PasswordChange::reason(null, ['password' => $new, 'password_clear' => 'secret']) === null);
$check('typed new password: revoke, changed', PasswordChange::reason($old, ['password' => $new, 'password_clear' => 'N3w-pass-123!']) === PasswordChange::REASON_CHANGED);
$check('hash changed without typed password (CLI/rehash): revoke, hash reason', PasswordChange::reason($old, ['password' => $new]) === PasswordChange::REASON_HASH);
$check('empty new hash: no revoke', PasswordChange::reason($old, ['password' => '']) === null);
$check('empty old hash: no revoke', PasswordChange::reason('', ['password' => $new]) === null);

// --- config.xml: no hidden pro_* field ----------------------------------------
$xml = simplexml_load_file($admin . '/config.xml');
$hidden = [];

foreach ($xml->xpath('//field') as $field) {
	$name = (string) $field['name'];

	if (ProParamsGuard::isManagedKey($name) && (string) $field['type'] === 'hidden') {
		$hidden[] = $name;
	}
}

$check('config.xml has no hidden pro_* field (' . implode(', ', $hidden) . ')', $hidden === []);

echo "pro-params-guard-test: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
