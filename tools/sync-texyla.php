<?php

declare(strict_types=1);

/**
 * Sesynchronizuje překlopený runtime Texyly do adresáře texyla/.
 *
 * Použití:
 *   php tools/sync-texyla.php [cesta-k-repozitáři-Texyla]
 *
 * Zdroj musí být čistý git strom. Manifest zaznamená zdrojový commit
 * a SHA-256 každého souboru; ruční zásahy do kopie pak odhalí
 * tools/check-sync.php. Kopie není fork: opravy vznikají upstream.
 */

$root = dirname(__DIR__);
$source = $argv[1] ?? dirname($root) . '/Texyla';
$target = $root . '/texyla';

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function git(string $repository, string ...$args): string
{
    $command = 'git -C ' . escapeshellarg($repository);

    foreach ($args as $arg) {
        $command .= ' ' . escapeshellarg($arg);
    }

    $output = [];
    $exitCode = 0;
    exec($command . ' 2>/dev/null', $output, $exitCode);

    if ($exitCode !== 0) {
        fail('Git příkaz selhal: ' . implode(' ', $args));
    }

    return trim(implode("\n", $output));
}

function readFileOrFail(string $path): string
{
    $content = file_get_contents($path);

    if ($content === false) {
        fail('Nelze přečíst ' . $path);
    }

    return $content;
}

/**
 * @return list<string>
 */
function neededIcons(string $libraryRoot): array
{
    $needed = [];

    $required = json_decode(
        readFileOrFail($libraryRoot . '/config/required-icons.json'),
        true,
        8,
        JSON_THROW_ON_ERROR,
    );

    if (is_array($required) && is_array($required['icons'] ?? null)) {
        foreach ($required['icons'] as $icon) {
            if (is_string($icon) && $icon !== '') {
                $needed[$icon] = true;
            }
        }
    }

    $toolbar = json_decode(
        readFileOrFail($libraryRoot . '/config/toolbar.json'),
        true,
        16,
        JSON_THROW_ON_ERROR,
    );

    if (is_array($toolbar) && is_array($toolbar['buttons'] ?? null)) {
        foreach ($toolbar['buttons'] as $button) {
            if (is_array($button) && is_string($button['icon'] ?? null) && $button['icon'] !== '') {
                $needed[$button['icon']] = true;
            }
        }
    }

    return array_keys($needed);
}

/**
 * @param array<string, string> $files Relativní cesta => obsah.
 */
function addTree(
    array &$files,
    string $sourceDir,
    string $targetPrefix,
    ?array $neededIcons = null,
): void {
    if (!is_dir($sourceDir)) {
        fail('Chybí adresář ' . $sourceDir);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $item) {
        if (!$item->isFile()) {
            continue;
        }

        $inside = str_replace('\\', '/', substr($item->getPathname(), strlen($sourceDir) + 1));

        if ($neededIcons !== null) {
            $parts = explode('/', $inside);
            $themeRelative = implode('/', array_slice($parts, 1));

            if (
                (str_starts_with($themeRelative, 'icons-svg/')
                    || str_starts_with($themeRelative, 'icons/'))
                && !in_array($themeRelative, $neededIcons, true)
            ) {
                continue;
            }
        }

        $files[$targetPrefix . '/' . $inside] = readFileOrFail($item->getPathname());
    }
}

function removeTree(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }

    if (is_link($path) || is_file($path)) {
        if (!unlink($path)) {
            fail('Nelze smazat ' . $path);
        }

        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            if (!rmdir($item->getPathname())) {
                fail('Nelze smazat adresář ' . $item->getPathname());
            }
        } elseif (!unlink($item->getPathname())) {
            fail('Nelze smazat ' . $item->getPathname());
        }
    }

    if (!rmdir($path)) {
        fail('Nelze smazat adresář ' . $path);
    }
}

$sourceReal = realpath($source);

if ($sourceReal === false || !is_dir($sourceReal . '/Texyla')) {
    fail('Zdroj Texyly neexistuje nebo nemá adresář Texyla/: ' . $source);
}

$libraryRoot = $sourceReal . '/Texyla';
$commit = git($sourceReal, 'rev-parse', 'HEAD');
$branch = git($sourceReal, 'rev-parse', '--abbrev-ref', 'HEAD');
$status = git($sourceReal, 'status', '--porcelain');

if (preg_match('/^[0-9a-f]{40}$/', $commit) !== 1) {
    fail('Nelze zjistit zdrojový commit Texyly.');
}

if ($status !== '') {
    fail('Zdrojový strom Texyly není čistý; sync se dělá jen z konkrétního commitu.');
}

$files = [
    'LICENSE' => readFileOrFail($sourceReal . '/LICENSE'),
    'NOTICE' => readFileOrFail($sourceReal . '/NOTICE'),
    'texyla.png' => readFileOrFail($libraryRoot . '/texyla.png'),
];

foreach (glob($libraryRoot . '/PHP/*.php') ?: [] as $path) {
    $files['PHP/' . basename($path)] = readFileOrFail($path);
}

addTree($files, $libraryRoot . '/PHP/Http', 'PHP/Http');
addTree($files, $libraryRoot . '/config', 'config');

$bundle = readFileOrFail($libraryRoot . '/Js/texyla.js');
$files['Js/texyla.js'] = preg_replace(
    '/\n\/\/# sourceMappingURL=[^\n]*\n?$/',
    "\n",
    $bundle,
) ?? $bundle;

addTree($files, $libraryRoot . '/themes', 'themes', neededIcons($libraryRoot));

// Tiché indexy do každého adresáře kopie.
$directories = ['.'];

foreach (array_keys($files) as $relative) {
    $directory = dirname($relative);

    while ($directory !== '.' && $directory !== '') {
        $directories[] = $directory;
        $directory = dirname($directory);
    }
}

foreach (array_unique($directories) as $directory) {
    $index = $directory === '.' ? 'index.php' : $directory . '/index.php';
    $files[$index] ??= "<?php\n\n// Ticho je zlato.\n";
}

ksort($files, SORT_STRING);

$hashes = [];

foreach ($files as $relative => $content) {
    $hashes[$relative] = hash('sha256', $content);
}

$manifest = [
    'format' => 1,
    'source' => [
        'repository' => 'Texyla',
        'branch' => $branch,
        'commit' => $commit,
    ],
    'files' => $hashes,
];

$files['MANIFEST.json'] = json_encode(
    $manifest,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
) . "\n";

$temp = $root . '/.texyla-sync-tmp-' . bin2hex(random_bytes(6));
$backup = $root . '/.texyla-sync-old-' . bin2hex(random_bytes(6));

try {
    foreach ($files as $relative => $content) {
        $path = $temp . '/' . $relative;
        $directory = dirname($path);

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            fail('Nelze vytvořit adresář ' . $directory);
        }

        if (file_put_contents($path, $content) === false) {
            fail('Nelze zapsat ' . $path);
        }
    }

    if (file_exists($target) && !rename($target, $backup)) {
        fail('Nelze odložit dosavadní adresář texyla/.');
    }

    if (!rename($temp, $target)) {
        if (file_exists($backup)) {
            rename($backup, $target);
        }

        fail('Nelze nahradit adresář texyla/.');
    }

    removeTree($backup);
} catch (Throwable $error) {
    removeTree($temp);

    if (!file_exists($target) && file_exists($backup)) {
        rename($backup, $target);
    }

    throw $error;
}

echo 'Texyla sesynchronizována: ' . count($files) . ' souborů z commitu '
    . substr($commit, 0, 7) . ' (' . $branch . ').' . PHP_EOL;
