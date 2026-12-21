<?php

declare(strict_types=1);

/**
 * Ověří překlopený runtime Texyly proti manifestu.
 *
 * Kopie v texyla/ se ručně neupravuje. Když kontrola selže, správná
 * oprava je nový sync z commitu Texyly, ne zásah do kopie.
 */

$root = dirname(__DIR__);
$target = $root . '/texyla';
$manifestPath = $target . '/MANIFEST.json';

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

if (!is_file($manifestPath)) {
    fail('Chybí texyla/MANIFEST.json; spusť php tools/sync-texyla.php.');
}

try {
    $manifest = json_decode(
        (string) file_get_contents($manifestPath),
        true,
        16,
        JSON_THROW_ON_ERROR,
    );
} catch (JsonException $error) {
    fail('texyla/MANIFEST.json není platný JSON: ' . $error->getMessage());
}

if (!is_array($manifest) || ($manifest['format'] ?? null) !== 1) {
    fail('texyla/MANIFEST.json nemá očekávaný formát.');
}

$source = $manifest['source'] ?? null;
$commit = is_array($source) ? ($source['commit'] ?? null) : null;

if (!is_string($commit) || preg_match('/^[0-9a-f]{40}$/', $commit) !== 1) {
    fail('Manifest nemá platný zdrojový commit Texyly.');
}

$expected = $manifest['files'] ?? null;

if (!is_array($expected) || $expected === []) {
    fail('Manifest neobsahuje seznam souborů.');
}

foreach ([
    'LICENSE',
    'NOTICE',
    'PHP/Editor.php',
    'PHP/Endpoint.php',
    'PHP/functions.php',
    'Js/texyla.js',
    'config/valid-syntax-keys.json',
    'config/endpoint-content-type.json',
    'config/texyla-emoticons.json',
    'themes/classic/theme.css',
    'themes/light/theme.css',
    'themes/modern/theme.css',
    'texyla.png',
] as $required) {
    if (!isset($expected[$required])) {
        fail('Manifest neobsahuje povinný soubor: ' . $required);
    }
}

$actual = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
);

foreach ($iterator as $item) {
    if ($item->isLink()) {
        fail('Kopie Texyly nesmí obsahovat symlink: ' . $item->getPathname());
    }

    if (!$item->isFile()) {
        continue;
    }

    $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($target) + 1));

    if ($relative === 'MANIFEST.json') {
        continue;
    }

    $actual[$relative] = hash_file('sha256', $item->getPathname());
}

ksort($expected, SORT_STRING);
ksort($actual, SORT_STRING);

foreach ($expected as $relative => $hash) {
    if (!is_string($relative) || !is_string($hash)) {
        fail('Manifest obsahuje neplatnou položku.');
    }

    if (!isset($actual[$relative])) {
        fail('V kopii Texyly chybí soubor: ' . $relative);
    }

    if (!hash_equals($hash, $actual[$relative])) {
        fail('Soubor kopie Texyly se liší od manifestu: ' . $relative);
    }
}

foreach (array_keys($actual) as $relative) {
    if (!isset($expected[$relative])) {
        fail('Kopie Texyly obsahuje soubor navíc: ' . $relative);
    }
}

$bundle = (string) file_get_contents($target . '/Js/texyla.js');

if (str_contains($bundle, 'sourceMappingURL')) {
    fail('texyla/Js/texyla.js nesmí odkazovat na source mapu.');
}

echo 'Sync OK: ' . count($actual) . ' souborů, Texyla ' . substr($commit, 0, 7) . '.' . PHP_EOL;
