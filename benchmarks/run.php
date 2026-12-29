<?php

/**
 * Measures how fast the package reads and writes large files, and how much memory it uses.
 *
 *   php benchmarks/run.php [--size=50] [--runs=5] [--against=path/to/another/copy]
 *
 * --size     Size of the generated files, in MB.
 * --runs     How many times each case runs. The table shows the median.
 * --against  Another copy of this repository, with its dependencies installed, to compare with.
 *
 * Prints a Markdown table. Exits with 1 if a case of this copy fails or handles
 * the wrong number of records; being slow is never a failure.
 */

require __DIR__ . '/cases.php';

$options = getopt('', ['size:', 'runs:', 'against:']);
$size = (int) ($options['size'] ?? 50);
$runs = (int) ($options['runs'] ?? 5);
$against = isset($options['against']) ? realpath($options['against']) : null;

if ($size < 1 || $runs < 1) {
    fwrite(STDERR, "--size and --runs must be at least 1\n");
    exit(1);
}

$copies = ['current' => dirname(__DIR__)];

if ($against !== null) {
    if ($against === false || !is_file($against . '/vendor/autoload.php')) {
        fwrite(STDERR, "--against must be a copy of the package with its dependencies installed\n");
        exit(1);
    }

    $copies['base'] = $against;
}

$directory = sys_get_temp_dir() . '/simple-json-benchmark-' . getmypid();
mkdir($directory);
register_shutdown_function(function () use ($directory) {
    array_map('unlink', glob($directory . '/*') ?: []);
    rmdir($directory);
});

$files = generateFiles($directory, $size);
$failed = false;

echo 'PHP ' . PHP_VERSION . ", files of {$size} MB, median of {$runs} runs.\n\n";
echo $against === null
    ? "| Case | Records | Time | Speed | Peak memory |\n|---|--:|--:|--:|--:|\n"
    : "| Case | Records | Time | Base time | Change | Speed | Peak memory | Base memory |\n|---|--:|--:|--:|--:|--:|--:|--:|\n";

foreach (CASES as $case => [$label, $file, $usesPackage]) {
    ['path' => $path, 'records' => $records] = $files[$file];
    $results = ['current' => [], 'base' => []];

    // The copies take turns, so that a slow moment of the machine affects both.
    for ($run = 0; $run < $runs; $run++) {
        foreach ($copies as $name => $root) {
            if ($name === 'base' && !$usesPackage) {
                continue;
            }

            $results[$name][] = runCase($root, $case, $path, $records, $directory . '/output.json');
        }
    }

    $current = summarize($results['current']);
    $base = summarize($results['base']);

    if ($current === null) {
        $failed = true;
    }

    $columns = [$label, number_format($records), seconds($current)];

    if ($against !== null) {
        $columns[] = seconds($base);
        $columns[] = $current && $base
            ? sprintf('%+.0f%%', ($current['seconds'] / $base['seconds'] - 1) * 100)
            : '–';
    }

    $columns[] = $current ? sprintf('%.0f MB/s', $current['bytes'] / 1e6 / $current['seconds']) : '–';
    $columns[] = megabytes($current);

    if ($against !== null) {
        $columns[] = megabytes($base);
    }

    echo '| ' . implode(' | ', $columns) . " |\n";
}

exit($failed ? 1 : 0);

/**
 * Runs a case in its own process, so that its peak memory is only its own.
 *
 * @return array{seconds: float, memory: int, bytes: int}|null  null when the case fails
 */
function runCase(string $root, string $case, string $path, int $records, string $output): ?array
{
    $command = [PHP_BINARY, __DIR__ . '/case.php', $root, $case, $path, (string) $records, $output];
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => STDERR], $pipes);

    if ($process === false) {
        return null;
    }

    $text = (string) stream_get_contents($pipes[1]);
    $exitCode = proc_close($process);
    $result = json_decode($text, true);

    if ($exitCode !== 0 || !is_array($result)) {
        fwrite(STDERR, "{$case} failed in {$root}\n{$text}\n");

        return null;
    }

    if ($result['records'] !== $records) {
        fwrite(STDERR, "{$case} handled {$result['records']} records of {$records} in {$root}\n");

        return null;
    }

    return ['seconds' => $result['seconds'], 'memory' => $result['memory'], 'bytes' => $result['bytes']];
}

/**
 * @param  list<array{seconds: float, memory: int, bytes: int}|null>  $results
 *
 * @return array{seconds: float, memory: int, bytes: int}|null  null when there are no results or any run failed
 */
function summarize(array $results): ?array
{
    if ($results === [] || in_array(null, $results, true)) {
        return null;
    }

    return [
        'seconds' => median(array_column($results, 'seconds')),
        'memory' => max(array_column($results, 'memory')),
        'bytes' => $results[0]['bytes'],
    ];
}

/**
 * @param  non-empty-list<float>  $values
 */
function median(array $values): float
{
    sort($values);
    $middle = intdiv(count($values), 2);

    return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
}

/**
 * @param  array{seconds: float, memory: int, bytes: int}|null  $result
 */
function seconds(?array $result): string
{
    return $result ? sprintf('%.3f s', $result['seconds']) : '–';
}

/**
 * @param  array{seconds: float, memory: int, bytes: int}|null  $result
 */
function megabytes(?array $result): string
{
    return $result ? sprintf('%.1f MB', $result['memory'] / 1e6) : '–';
}
