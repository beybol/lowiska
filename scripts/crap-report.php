<?php

/**
 * CRAP report for the changed files only — the advisory metric of
 * `/review-implementation`.
 *
 * PHPUnit's crap4j XML lists every method of the code-coverage source, keyed by
 * namespace + class, without file paths. This script maps the given file paths
 * to class names through composer.json's PSR-4 autoload map and prints the
 * methods of those classes whose CRAP index exceeds the threshold.
 *
 * CRAP = complexity² × (1 − coverage)³ + complexity — high for code that is
 * both branchy and weakly covered, i.e. the riskiest to change.
 *
 * Usage (paths from stdin, one per line, e.g. the review's changed-file list):
 *
 *   git diff --name-only … | php scripts/crap-report.php <crap4j.xml> [threshold=30]
 *
 * Advisory only: the exit code is 0 whatever the result, 1 only on bad input.
 */
if ($argc < 2) {
    fwrite(STDERR, "Usage: php scripts/crap-report.php <crap4j.xml> [threshold=30] < changed-files\n");
    exit(1);
}

$reportPath = $argv[1];
$threshold = isset($argv[2]) ? (float) $argv[2] : 30.0;

if (! is_file($reportPath)) {
    fwrite(STDERR, "Report not found: {$reportPath}\n");
    exit(1);
}

$composer = json_decode((string) file_get_contents(__DIR__.'/../composer.json'), true);
$psr4 = $composer['autoload']['psr-4'] ?? [];

/** Map a repo-relative path to a fully qualified class name, or null. */
$classFor = static function (string $path) use ($psr4): ?string {
    $path = str_replace('\\', '/', trim($path));

    if (! str_ends_with($path, '.php')) {
        return null;
    }

    foreach ($psr4 as $namespace => $directories) {
        foreach ((array) $directories as $directory) {
            $directory = rtrim(str_replace('\\', '/', $directory), '/').'/';

            if (str_starts_with($path, $directory)) {
                $relative = substr($path, strlen($directory), -strlen('.php'));

                return rtrim($namespace, '\\').'\\'.str_replace('/', '\\', $relative);
            }
        }
    }

    return null;
};

function class_basename_of(string $class): string
{
    $position = strrpos($class, '\\');

    return $position === false ? $class : substr($class, $position + 1);
}

$classes = [];

foreach (file('php://stdin', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $path) {
    $class = $classFor($path);

    if ($class !== null) {
        $classes[$class] = trim($path);
    }
}

if ($classes === []) {
    echo "CRAP: no autoloaded PHP classes among the changed files — nothing to report.\n";
    exit(0);
}

$xml = simplexml_load_file($reportPath);

if ($xml === false) {
    fwrite(STDERR, "Not a readable crap4j XML: {$reportPath}\n");
    exit(1);
}

$analysed = 0;
$seen = [];
$over = [];

foreach ($xml->methods->method ?? [] as $method) {
    // PHPUnit writes a fully qualified className; older crap4j writers gave the
    // short name next to <package>, so accept both.
    $class = (string) $method->className;

    if (! str_contains($class, '\\') && (string) $method->package !== '') {
        $class = (string) $method->package.'\\'.$class;
    }

    if (! isset($classes[$class])) {
        continue;
    }

    $analysed++;
    $seen[$class] = true;
    $crap = (float) $method->crap;

    if ($crap > $threshold) {
        $over[] = [
            'file' => $classes[$class],
            'method' => class_basename_of($class).'::'.(string) $method->methodName,
            'crap' => $crap,
            'complexity' => (int) $method->complexity,
            'coverage' => (float) $method->coverage,
        ];
    }
}

usort($over, static fn (array $a, array $b): int => $b['crap'] <=> $a['crap']);

printf("CRAP (threshold %s) — %d method(s) analysed in %d changed class(es).\n", $threshold, $analysed, count($seen));

$missing = array_diff_key($classes, $seen);

if ($missing !== []) {
    echo 'Not in the report (no methods, or outside the coverage source): '.implode(', ', $missing)."\n";
}

if ($over === []) {
    echo "No method above the threshold.\n";
    exit(0);
}

echo "\n| Method | CRAP | Complexity | Coverage | File |\n|---|---:|---:|---:|---|\n";

foreach ($over as $row) {
    printf("| `%s` | %.1f | %d | %.0f%% | `%s` |\n", $row['method'], $row['crap'], $row['complexity'], $row['coverage'], $row['file']);
}

exit(0);
