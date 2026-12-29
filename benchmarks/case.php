<?php

/**
 * Runs one case once and prints its result as JSON. Called by run.php.
 *
 *   php case.php <copy of the package> <case> <input file> <number of records in it> <output file>
 */

use DiamondDove\SimpleJson\SimpleJsonReader;
use DiamondDove\SimpleJson\SimpleJsonWriter;

[, $root, $case, $path, $expected, $output] = $argv;

require $root . '/vendor/autoload.php';
require __DIR__ . '/cases.php';

ini_set('memory_limit', '-1');

$records = 0;
$start = hrtime(true);

switch ($case) {
    case 'read-small':
    case 'read-large':
        foreach (SimpleJsonReader::create($path)->get() as $record) {
            $records++;
        }

        break;

    case 'read-key':
        foreach (SimpleJsonReader::create($path)->at('data')->get() as $record) {
            $records++;
        }

        break;

    case 'write-small':
        $writer = SimpleJsonWriter::create($output);

        for ($i = 0; $i < $expected; $i++) {
            $writer->push(smallRecord($i));
        }

        unset($writer);

        break;

    case 'json-decode':
        $records = count(json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));

        break;

    default:
        fwrite(STDERR, "Unknown case {$case}\n");
        exit(1);
}

$result = [
    'seconds' => (hrtime(true) - $start) / 1e9,
    'memory' => memory_get_peak_usage(true),
    'bytes' => filesize($path),
    'records' => $records,
];

if ($case === 'write-small') {
    // Not measured: checks that what was written is valid and complete.
    $result['bytes'] = filesize($output);
    $result['records'] = count(json_decode(file_get_contents($output), true, flags: JSON_THROW_ON_ERROR));
}

echo json_encode($result);
