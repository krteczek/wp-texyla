<?php

declare(strict_types=1);

/**
 * Sestaví instalační ZIP pluginu.
 *
 * Balíček obsahuje jen runtime: bootstrap, glue, překlopenou Texylu,
 * jazyky, readme, licenci a changelog. Žádný vendor, testy, nástroje
 * ani dokumentace. Sestavení je deterministické a předchozí ZIP se
 * nahradí až po úspěšném sestavení nového.
 */

$root = dirname(__DIR__);
$buildDir = $root . '/build';
$zipPath = $buildDir . '/wp-texyla.zip';

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function removeTree(string $path): void
{
    if (!file_exists($path) && !is_link($path)) {
        return;
    }

    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($iterator as $item) {
        if ($item->isDir() && !$item->isLink()) {
            rmdir($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }

    rmdir($path);
}

/**
 * @param array<string, string> $files Cesta v archivu => cesta na disku.
 */
function addTree(array &$files, string $sourceDir, string $archivePrefix): void
{
    if (!is_dir($sourceDir)) {
        fail('Chybí adresář ' . $sourceDir);
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $item) {
        if ($item->isLink()) {
            fail('Balíček nesmí obsahovat symlink: ' . $item->getPathname());
        }

        if (!$item->isFile()) {
            continue;
        }

        $relative = str_replace('\\', '/', substr($item->getPathname(), strlen($sourceDir) + 1));
        $files[$archivePrefix . '/' . $relative] = $item->getPathname();
    }
}

/**
 * @param array<string, string> $files Cesta v archivu => cesta na disku.
 */
function writeDeterministicZip(string $path, array $files): void
{
    ksort($files, SORT_STRING);

    $body = '';
    $central = '';
    $offset = 0;
    $dosDate = 0x21; // 1980-01-01
    $dosTime = 0;

    foreach ($files as $name => $source) {
        $data = file_get_contents($source);

        if ($data === false) {
            fail('Nelze přečíst ' . $source);
        }

        $crc = crc32($data);
        $size = strlen($data);
        $nameLength = strlen($name);

        $local = pack(
            'VvvvvvVVVvv',
            0x04034b50,
            20,
            0,
            0,
            $dosTime,
            $dosDate,
            $crc,
            $size,
            $size,
            $nameLength,
            0,
        ) . $name . $data;

        $central .= pack(
            'VvvvvvvVVVvvvvvVV',
            0x02014b50,
            20,
            20,
            0,
            0,
            $dosTime,
            $dosDate,
            $crc,
            $size,
            $size,
            $nameLength,
            0,
            0,
            0,
            0,
            0,
            $offset,
        ) . $name;

        $body .= $local;
        $offset += strlen($local);
    }

    $centralOffset = $offset;
    $body .= $central;
    $body .= pack(
        'VvvvvVVv',
        0x06054b50,
        0,
        0,
        count($files),
        count($files),
        strlen($central),
        $centralOffset,
        0,
    );

    if (file_put_contents($path, $body) === false) {
        fail('Nelze zapsat ' . $path);
    }
}

// Kopie Texyly musí sedět s manifestem ještě před sestavením.
$checkOutput = [];
$checkExit = 0;
exec(
    escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tools/check-sync.php') . ' 2>&1',
    $checkOutput,
    $checkExit,
);

if ($checkExit !== 0) {
    fail(implode(PHP_EOL, $checkOutput));
}

$files = [];

foreach (['wp-texyla.php', 'index.php', 'readme.txt', 'LICENSE', 'CHANGELOG.md'] as $file) {
    if (!is_file($root . '/' . $file)) {
        fail('Chybí povinný soubor: ' . $file);
    }

    $files['wp-texyla/' . $file] = $root . '/' . $file;
}

addTree($files, $root . '/assets', 'wp-texyla/assets');
addTree($files, $root . '/includes', 'wp-texyla/includes');
addTree($files, $root . '/languages', 'wp-texyla/languages');
addTree($files, $root . '/texyla', 'wp-texyla/texyla');

foreach (array_keys($files) as $name) {
    $basename = strtolower(basename($name));

    if ($basename === 'debug.php' || str_ends_with($basename, '.log') || str_ends_with($basename, '.map')) {
        fail('ZIP by obsahoval zakázaný soubor: ' . $name);
    }
}

if (!is_dir($buildDir) && !mkdir($buildDir, 0777, true) && !is_dir($buildDir)) {
    fail('Nelze vytvořit adresář ' . $buildDir);
}

$tempZip = $buildDir . '/.wp-texyla-' . bin2hex(random_bytes(6)) . '.zip';

try {
    writeDeterministicZip($tempZip, $files);

    if (!rename($tempZip, $zipPath)) {
        fail('Nelze nahradit ' . $zipPath);
    }
} catch (Throwable $error) {
    removeTree($tempZip);
    throw $error;
}

echo 'ZIP OK: ' . count($files) . ' položek, ' . $zipPath . PHP_EOL;
