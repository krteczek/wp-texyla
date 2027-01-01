<?php

declare(strict_types=1);

/**
 * Ověří strukturu instalačního ZIPu bez rozbalení do repozitáře.
 */

$zipPath = $argv[1] ?? dirname(__DIR__) . '/build/wp-texyla.zip';

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if (!is_file($zipPath)) {
    fail('ZIP neexistuje: ' . $zipPath);
}

if (!class_exists(PharData::class)) {
    fail('PHP rozšíření Phar není dostupné.');
}

try {
    $zip = new PharData($zipPath);
} catch (Throwable $error) {
    fail('ZIP nelze otevřít: ' . $error->getMessage());
}

$required = [
    'wp-texyla/wp-texyla.php',
    'wp-texyla/includes/WpTexyla.php',
    'wp-texyla/texyla/MANIFEST.json',
    'wp-texyla/texyla/LICENSE',
    'wp-texyla/texyla/NOTICE',
    'wp-texyla/texyla/PHP/Editor.php',
    'wp-texyla/texyla/PHP/Endpoint.php',
    'wp-texyla/texyla/Js/texyla.js',
    'wp-texyla/texyla/themes/classic/theme.css',
    'wp-texyla/texyla/texyla.png',
    'wp-texyla/readme.txt',
    'wp-texyla/LICENSE',
    'wp-texyla/CHANGELOG.md',
    'wp-texyla/assets/icon.svg',
    'wp-texyla/assets/banner.svg',
    'wp-texyla/assets/icon-128x128.png',
    'wp-texyla/assets/icon-256x256.png',
    'wp-texyla/assets/banner-772x250.png',
    'wp-texyla/assets/banner-1544x500.png',
];

$forbidden = [
    'wp-texyla/vendor/',
    'wp-texyla/tests/',
    'wp-texyla/tools/',
    'wp-texyla/docs/',
    'wp-texyla/phpstan-stubs/',
    'wp-texyla/composer.json',
    'wp-texyla/composer.lock',
    'wp-texyla/phpunit',
    'wp-texyla/phpstan',
    'wp-texyla/AGENTS.md',
    '/.git/',
];

foreach ($required as $entry) {
    if (!$zip->offsetExists($entry)) {
        fail('ZIP neobsahuje: ' . $entry);
    }
}

$real = realpath($zipPath);

if ($real === false) {
    fail('Nelze zjistit cestu k ZIPu.');
}

$prefix = 'phar://' . str_replace('\\', '/', $real) . '/';
$count = 0;
$entries = [];

foreach (new RecursiveIteratorIterator($zip) as $file) {
    $path = str_replace('\\', '/', $file->getPathname());

    if (!str_starts_with($path, $prefix)) {
        fail('Neočekávaná cesta v ZIPu: ' . $path);
    }

    $entry = substr($path, strlen($prefix));

    if ($entry === '' || str_starts_with($entry, '/') || str_contains($entry, '..')) {
        fail('Neplatná cesta v ZIPu: ' . $entry);
    }

    if (!str_starts_with($entry, 'wp-texyla/')) {
        fail('Položka není pod wp-texyla/: ' . $entry);
    }

    foreach ($forbidden as $needle) {
        if (str_contains('/' . $entry, $needle)) {
            fail('ZIP obsahuje zakázanou položku: ' . $entry);
        }
    }

    $basename = strtolower(basename($entry));

    if ($basename === 'debug.php' || str_ends_with($basename, '.log') || str_ends_with($basename, '.map')) {
        fail('ZIP obsahuje zakázaný soubor: ' . $entry);
    }

    $entries[] = $entry;
    $count++;
}

if ($count === 0) {
    fail('ZIP je prázdný.');
}

$bootstrap = $zip['wp-texyla/wp-texyla.php']->getContent();

if (preg_match('/Version:\s*([0-9]+\.[0-9]+\.[0-9]+)/', $bootstrap, $header) !== 1) {
    fail('wp-texyla.php nemá platnou hlavičku Version.');
}

if (preg_match("/WP_TEXYLA_VERSION', '([^']+)'/", $bootstrap, $constant) !== 1) {
    fail('wp-texyla.php nemá platnou konstantu WP_TEXYLA_VERSION.');
}

if ($header[1] !== $constant[1]) {
    fail('Verze v hlavičce a WP_TEXYLA_VERSION se liší.');
}

if (preg_match('/Requires Plugins:\s*wp-texy\b/', $bootstrap) !== 1) {
    fail('wp-texyla.php nedeklaruje závislost na wp-texy.');
}

$manifest = json_decode(
    $zip['wp-texyla/texyla/MANIFEST.json']->getContent(),
    true,
    16,
    JSON_THROW_ON_ERROR,
);

$commit = is_array($manifest) && is_array($manifest['source'] ?? null)
    ? ($manifest['source']['commit'] ?? null)
    : null;

if (!is_string($commit) || preg_match('/^[0-9a-f]{40}$/', $commit) !== 1) {
    fail('Manifest v ZIPu nemá platný zdrojový commit Texyly.');
}

// Úplný seznam povolených cest: neočekávaný soubor v distribuovaném
// adresáři nesmí projít. Kopie Texyly musí přesně odpovídat manifestu.
$manifestFiles = is_array($manifest) && is_array($manifest['files'] ?? null)
    ? array_keys($manifest['files'])
    : null;

if ($manifestFiles === null) {
    fail('Manifest v ZIPu nemá seznam souborů.');
}

$allowedExact = [
    'wp-texyla/wp-texyla.php',
    'wp-texyla/index.php',
    'wp-texyla/readme.txt',
    'wp-texyla/LICENSE',
    'wp-texyla/CHANGELOG.md',
    'wp-texyla/texyla/MANIFEST.json',
];

foreach ($manifestFiles as $file) {
    if (!is_string($file)) {
        fail('Manifest v ZIPu má neplatnou cestu souboru.');
    }

    $allowedExact[] = 'wp-texyla/texyla/' . $file;
}

foreach ($entries as $entry) {
    if (in_array($entry, $allowedExact, true)) {
        continue;
    }

    $isInclude = preg_match('#^wp-texyla/includes/[^/]+\.php$#', $entry) === 1;
    $isLanguage = preg_match('#^wp-texyla/languages/[^/]+\.(?:php|po|mo)$#', $entry) === 1;
    $isAsset = preg_match('#^wp-texyla/assets/[^/]+\.(?:svg|png)$#', $entry) === 1;

    if (!$isInclude && !$isLanguage && !$isAsset) {
        fail('ZIP obsahuje nepovolenou položku: ' . $entry);
    }
}

$bundle = $zip['wp-texyla/texyla/Js/texyla.js']->getContent();

if (str_contains($bundle, 'sourceMappingURL')) {
    fail('JS bundle v ZIPu odkazuje na source mapu.');
}

echo 'ZIP OK: ' . $count . ' položek, verze ' . $header[1]
    . ', Texyla ' . substr($commit, 0, 7) . '.' . PHP_EOL;
