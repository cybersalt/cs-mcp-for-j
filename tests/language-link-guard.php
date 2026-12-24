<?php

/**
 * Links in the language files must quote their address with a plain ' or an
 * escaped ". With &quot; the browser takes the quote mark as part of the
 * address and the link goes nowhere (three links in all 17 languages, until
 * after 2.19.4).
 *
 * Run: php tests/language-link-guard.php
 */

declare(strict_types=1);

$files = 0;
$bad   = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__), FilesystemIterator::SKIP_DOTS)) as $file) {
	if ($file->getExtension() !== 'ini' || preg_match('#[\\\\/](node_modules|vendor|\.joomla-brain)[\\\\/]#', $file->getPathname())) {
		continue;
	}

	$files++;

	foreach (file($file->getPathname()) as $i => $line) {
		if (preg_match('/<[^>]*=\s*&quot;/', $line)) {
			$bad[] = $file->getPathname() . ':' . ($i + 1) . ' ' . strtok($line, '=');
		}
	}
}

if ($files < 17) {
	fwrite(STDERR, "Found only $files language files; is this the repository?\n");
	exit(1);
}

if ($bad !== []) {
	fwrite(STDERR, "Attributes quoted with &quot; (the link breaks):\n  " . implode("\n  ", $bad) . "\n");
	exit(1);
}

echo "OK: $files language files, no attribute quoted with &quot;.\n";
