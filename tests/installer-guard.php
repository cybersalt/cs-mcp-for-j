<?php

/**
 * Guard (#73): installs and uninstalls go through Installer::getInstance(),
 * never a private `new Installer()`.
 *
 * Extension install scripts (GDPR 2.30 is one) call
 * Installer::getInstance()->getPath('source'). With a private instance that
 * shared one has no source path, the script gives up and Joomla rolls the
 * install back ("Install path does not exist… Custom install routine
 * failure"). Joomla's own Extensions: Install uses getInstance() and installs
 * from the unpacked manifest folder ($package['dir']), so install_extension
 * does the same.
 *
 * Reads the PHP tokens, so the words in a comment don't count.
 *
 * Run: php tests/installer-guard.php
 */

declare(strict_types=1);

$root = dirname(__DIR__) . '/packages';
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

// --- No `new Installer(` anywhere in packages/ --------------------------------
$found = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
	if ($file->getExtension() !== 'php') {
		continue;
	}

	$tokens = token_get_all((string) file_get_contents($file->getPathname()));
	$count  = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_NEW) {
			continue;
		}

		// The class name is the next token that isn't whitespace.
		for ($j = $i + 1; $j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE; $j++);

		$class = is_array($tokens[$j] ?? null) ? $tokens[$j][1] : '';

		if ($class === 'Installer' || str_ends_with($class, '\\Installer')) {
			$found[] = substr($file->getPathname(), strlen($root) + 1) . ':' . $tokens[$i][2];
		}
	}
}

$check('no `new Installer()` in packages/ (' . implode(', ', $found) . ')', $found === []);

// --- install_extension matches Joomla's Install screen ------------------------
$tool = (string) file_get_contents($root . '/plg_system_csmcpforj/src/Tools/Extensions/InstallExtensionTool.php');

$check('install_extension uses Installer::getInstance()', str_contains($tool, 'Installer::getInstance()'));
$check('install_extension installs from $package[\'dir\']', str_contains($tool, "->install(\$package['dir'])"));

echo "installer-guard: $pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
