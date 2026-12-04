<?php

/**
 * Build the WordPress.org copy of a free CodeOn plugin.
 *
 *   php bin/wporg-build.php --plugin=<plugin dir> --framework=<framework dir> \
 *       --slug=<wordpress.org slug> --prefix='CodeOn\GeorgianLocations\Vendor' \
 *       --out=<output dir>
 *
 * Writes <out>/<slug>/ and <out>/<slug>.zip (folder <slug>/ inside).
 *
 * What it does, and why:
 *   1. Copies the plugin, minus development files and anything listed in
 *      the plugin's `.distignore` (one path per line, relative to the
 *      plugin root).
 *   2. Bundles the framework into vendor/codeon/framework/ WITHOUT the
 *      paid-plugin plumbing listed in the framework's wporg-exclude.txt
 *      (license keys, codeon.ge updates and installs, watermarks,
 *      payment gateways). The WordPress.org directory bans that code.
 *   3. Renames the framework namespace `CodeOn\Framework` to
 *      `<prefix>\Framework` in every PHP file. Paid plugins share one
 *      framework copy through the Jetpack autoloader, which picks the
 *      highest version per namespace; a trimmed copy under the shared
 *      name could win and leave a paid plugin without its license
 *      classes. Under its own name it never mixes with theirs.
 *   4. Gives the framework's strings the plugin's text domain, so
 *      translate.wordpress.org covers them.
 *   5. Replaces the Jetpack autoloader with a small PSR-4 autoloader at
 *      vendor/autoload_packages.php (the file the plugins already load).
 *   6. Refuses to finish if a PHP file fails `php -l` or the output still
 *      contains code the directory rejects (updaters, codeon.ge
 *      downloads, license calls, the unrenamed namespace).
 */

declare(strict_types=1);

const MARKER = '.wporg-build';

/** Always left out of the plugin copy (plus the plugin's .distignore). */
const PLUGIN_EXCLUDES = [
    '.git', '.github', '.gitignore', '.gitattributes', '.distignore', '.editorconfig',
    '.DS_Store', 'vendor', 'node_modules', 'tests', 'tools', 'phpunit.xml',
    'phpunit.xml.dist', 'phpstan.neon', 'phpstan.neon.dist', 'phpcs.xml', 'phpcs.xml.dist',
];

/** Framework entries copied into vendor/codeon/framework/ (then trimmed). */
const FRAMEWORK_INCLUDES = ['src', 'assets', 'composer.json', 'LICENSE'];

/** Text in the output that means the build is not directory-safe. */
const FORBIDDEN = [
    '/CodeOn(?:\\\\){1,2}Framework\b/' => 'unrenamed CodeOn\\Framework reference',
    '/validate-license|release-license-domain|tamper-report/' => 'license call to codeon.ge',
    '/codeon\.ge\/api\/(?:download|v1\/updates)/' => 'download or update from codeon.ge',
    '/Plugin_Upgrader|site_transient_update_plugins|PucFactory/' => 'plugin installer or updater',
    '/^\s*\*?\s*Update URI:/m' => 'Update URI header',
    '/codeon_install/' => 'codeon.ge install action',
];

function fail(string $message): never
{
    fwrite(STDERR, "wporg-build: {$message}\n");
    exit(1);
}

function rel(string $base, string $path): string
{
    return ltrim(substr($path, strlen($base)), '/');
}

/** @return list<string> */
function readList(string $file): array
{
    if (!is_file($file)) {
        return [];
    }
    $out = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line !== '' && $line[0] !== '#') {
            $out[] = $line;
        }
    }
    return $out;
}

/** True when `$relPath` equals an entry or sits inside an entry ending in "/". */
function listed(string $relPath, array $entries): bool
{
    foreach ($entries as $entry) {
        $entry = rtrim($entry, '/');
        if ($relPath === $entry || str_starts_with($relPath, $entry . '/')) {
            return true;
        }
    }
    return false;
}

/** @return list<string> absolute file paths under $dir, sorted */
function filesUnder(string $dir): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if ($file->isFile()) {
            $out[] = $file->getPathname();
        }
    }
    sort($out);
    return $out;
}

function copyFile(string $from, string $to): void
{
    if (!is_dir(dirname($to)) && !mkdir(dirname($to), 0755, true)) {
        fail("cannot create " . dirname($to));
    }
    if (!copy($from, $to)) {
        fail("cannot copy {$from}");
    }
}

/** Remove a previous build of ours; refuses any directory without the marker. */
function clearPreviousBuild(string $dir): void
{
    if (!file_exists($dir)) {
        return;
    }
    if (!is_file($dir . '/' . MARKER)) {
        fail("{$dir} exists and was not made by this script; remove it yourself or pick another --out");
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($dir);
}

// ── arguments ──────────────────────────────────────────────────────────

$opts = getopt('', ['plugin:', 'framework:', 'slug:', 'prefix:', 'out:']);
foreach (['plugin', 'framework', 'slug', 'prefix', 'out'] as $required) {
    if (!isset($opts[$required]) || !is_string($opts[$required]) || $opts[$required] === '') {
        fail("missing --{$required}=… (see the comment at the top of this file)");
    }
}
$pluginDir    = realpath($opts['plugin']) ?: fail('--plugin is not a directory');
$frameworkDir = realpath($opts['framework']) ?: fail('--framework is not a directory');
$slug         = $opts['slug'];
$prefix       = trim($opts['prefix'], '\\');
if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
    fail('--slug must look like a WordPress.org slug (lowercase, dashes)');
}
if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*$/', $prefix)) {
    fail('--prefix must be a PHP namespace, e.g. CodeOn\\GeorgianLocations\\Vendor');
}
if (!is_file($frameworkDir . '/src/Plugin/HubRegistry.php')) {
    fail('--framework does not look like codeon/framework (no src/Plugin/HubRegistry.php)');
}
if (!is_dir($opts['out']) && !mkdir($opts['out'], 0755, true)) {
    fail('cannot create --out');
}
$outDir  = realpath($opts['out']);
$dest    = $outDir . '/' . $slug;
$zipPath = $outDir . '/' . $slug . '.zip';

clearPreviousBuild($dest);
if (is_file($zipPath)) {
    unlink($zipPath);
}
mkdir($dest, 0755, true);
touch($dest . '/' . MARKER);

// ── 1. plugin files ────────────────────────────────────────────────────

$pluginExcludes = array_merge(PLUGIN_EXCLUDES, readList($pluginDir . '/.distignore'));
foreach ([$frameworkDir, $outDir] as $inside) {
    if (str_starts_with($inside . '/', $pluginDir . '/')) {
        $pluginExcludes[] = rel($pluginDir, $inside);
    }
}
foreach (filesUnder($pluginDir) as $file) {
    $relPath = rel($pluginDir, $file);
    if (listed($relPath, $pluginExcludes) || basename($file) === '.DS_Store') {
        continue;
    }
    copyFile($file, $dest . '/' . $relPath);
}

// ── 2. trimmed framework ───────────────────────────────────────────────

$frameworkExcludes = readList($frameworkDir . '/wporg-exclude.txt');
if ($frameworkExcludes === []) {
    fail('the framework has no wporg-exclude.txt; it is older than this build script expects');
}
$fwDest = $dest . '/vendor/codeon/framework';
foreach (filesUnder($frameworkDir) as $file) {
    $relPath = rel($frameworkDir, $file);
    if (!listed($relPath, FRAMEWORK_INCLUDES) || listed($relPath, $frameworkExcludes) || basename($file) === '.DS_Store') {
        continue;
    }
    copyFile($file, $fwDest . '/' . $relPath);
}

// ── 3 + 4. rename the namespace, give framework strings our text domain ─

$renamed = 0;
foreach (filesUnder($dest) as $file) {
    // PHP code, plus the bundled framework's composer.json (its autoload map).
    if (!str_ends_with($file, '.php') && $file !== $fwDest . '/composer.json') {
        continue;
    }
    $code = (string) file_get_contents($file);
    $new = preg_replace_callback(
        '/CodeOn((?:\\\\){1,2})Framework\b/',
        static fn (array $m): string => str_replace('\\', $m[1], $prefix) . $m[1] . 'Framework',
        $code
    );
    if (str_starts_with($file, $fwDest . '/')) {
        $new = str_replace(["'codeon-framework'", '"codeon-framework"'], ["'{$slug}'", "\"{$slug}\""], $new);
    }
    if ($new !== $code) {
        file_put_contents($file, $new);
        $renamed++;
    }
}

// ── 5. autoloader ──────────────────────────────────────────────────────

$composer = json_decode((string) file_get_contents($pluginDir . '/composer.json'), true);
if (!is_array($composer)) {
    fail('cannot read the plugin composer.json');
}
$autoload = $composer['autoload'] ?? [];
if (array_diff(array_keys($autoload), ['psr-4']) !== []) {
    fail('only psr-4 autoload entries are supported in the plugin composer.json');
}
$map = [$prefix . '\\Framework\\' => 'vendor/codeon/framework/src/'];
foreach ((array) ($autoload['psr-4'] ?? []) as $ns => $path) {
    $map[(string) $ns] = rtrim((string) $path, '/') . '/';
}
$mapCode = '';
foreach ($map as $ns => $path) {
    $mapCode .= '        ' . var_export($ns, true) . ' => $root . ' . var_export($path, true) . ",\n";
}
file_put_contents($dest . '/vendor/autoload_packages.php', <<<PHP
<?php
/**
 * PSR-4 autoloader for this plugin and its bundled CodeOn framework.
 * Generated by codeon/framework bin/wporg-build.php — do not edit.
 */

defined('ABSPATH') || exit;

spl_autoload_register(static function (string \$class): void {
    \$root = dirname(__DIR__) . '/';
    \$map  = [
{$mapCode}    ];
    foreach (\$map as \$prefix => \$dir) {
        if (strncmp(\$class, \$prefix, strlen(\$prefix)) !== 0) {
            continue;
        }
        \$file = \$dir . str_replace('\\\\', '/', substr(\$class, strlen(\$prefix))) . '.php';
        if (is_file(\$file)) {
            require \$file;
        }
        return;
    }
});

PHP);

// ── 6. checks ──────────────────────────────────────────────────────────

$problems = [];
foreach (filesUnder($dest) as $file) {
    $relPath = rel($dest, $file);
    if (str_ends_with($file, '.php')) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file) . ' 2>&1', $lint, $status);
        if ($status !== 0) {
            $problems[] = "{$relPath}: " . implode(' ', $lint);
        }
        $lint = [];
    }
    if (!preg_match('/\.(php|js|txt|json)$/', $file)) {
        continue;
    }
    $text = (string) file_get_contents($file);
    foreach (FORBIDDEN as $pattern => $what) {
        if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
            $line = substr_count(substr($text, 0, $m[0][1]), "\n") + 1;
            $problems[] = "{$relPath}:{$line}: {$what} ({$m[0][0]})";
        }
    }
}
if ($problems !== []) {
    fail("the build is not WordPress.org-safe:\n  " . implode("\n  ", $problems));
}

// ── zip ────────────────────────────────────────────────────────────────

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fail("cannot write {$zipPath}");
}
$count = 0;
foreach (filesUnder($dest) as $file) {
    if (basename($file) === MARKER) {
        continue;
    }
    $zip->addFile($file, $slug . '/' . rel($dest, $file));
    $count++;
}
$zip->close();

printf("wporg-build: %s — %d files, %d files renamed → %s\n", $slug, $count, $renamed, $zipPath);
