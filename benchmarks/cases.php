<?php

/**
 * Each case has a label, the file it works on, and whether it uses the package.
 */
const CASES = [
    'read-small' => ['Read, records of ~130 B', 'small', true],
    'read-large' => ['Read, records of ~1.5 MB', 'large', true],
    'read-key' => ["Read under a key, `at('data')`", 'wrapped', true],
    'write-small' => ['Write, records of ~130 B', 'small', true],
    'json-decode' => ['For reference: `json_decode` of the whole file', 'small', false],
];

/**
 * @return array<string, mixed>
 */
function smallRecord(int $i): array
{
    $names = ['José Pérez', 'Ana "La Jefa" Núñez', 'John {Smith}', '李小龍', "Marie O'Neil", 'Luis [admin]'];

    return [
        'id' => $i,
        'name' => $names[$i % 6],
        'email' => "user{$i}@example.com",
        'age' => 18 + $i % 70,
        'active' => $i % 2 === 1,
        'score' => ($i * 7919 % 100000) / 100,
        'city' => 'Santo Domingo',
    ];
}

/**
 * The files are written by hand, not with the package, so that a bug in the
 * writer cannot hide one in the reader.
 *
 * @return array<string, array{path: string, records: int}>
 */
function generateFiles(string $directory, int $megabytes): array
{
    $largeRecord = fn (int $i): array => ['id' => $i, 'rows' => array_map('smallRecord', range(1, 11500))];

    return [
        'small' => generateFile($directory . '/small.json', $megabytes, 'smallRecord'),
        'large' => generateFile($directory . '/large.json', $megabytes, $largeRecord),
        'wrapped' => generateFile($directory . '/wrapped.json', $megabytes, 'smallRecord', '{"total":1,"data":[', ']}'),
    ];
}

/**
 * @param  callable(int): array<string, mixed>  $record
 *
 * @return array{path: string, records: int}
 */
function generateFile(string $path, int $megabytes, callable $record, string $start = '[', string $end = ']'): array
{
    $file = fopen($path, 'wb');
    $bytes = fwrite($file, $start);
    $records = 0;

    while ($bytes < $megabytes * 1e6) {
        $json = json_encode($record($records), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $bytes += fwrite($file, ($records > 0 ? ',' : '') . $json);
        $records++;
    }

    fwrite($file, $end);
    fclose($file);

    return ['path' => $path, 'records' => $records];
}
