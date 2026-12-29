<?php

namespace DiamondDove\SimpleJson\Tests;

use DiamondDove\SimpleJson\Exceptions\InvalidJsonException;
use DiamondDove\SimpleJson\Reader\JsonCollectionStreamReader;
use DiamondDove\SimpleJson\SimpleJsonReader;
use DiamondDove\SimpleJson\SimpleJsonWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\TemporaryDirectory\TemporaryDirectory;

class SimpleJsonReaderTest extends TestCase
{
    protected SimpleJsonReader $jsonReader;

    public function setUp(): void
    {
        $this->jsonReader = new SimpleJsonReader($this->getPath('users.json'));
    }

    public function testGetUserShortFile(): void
    {
        $this->assertNotEmpty($this->jsonReader->get()->toArray());
    }

    public function testCanGetUserEmptyFile(): void
    {
        $this->assertEmpty((new SimpleJsonReader($this->getPath('emptyFile.json')))->get()->toArray());
    }

    public function testCanGetLargeFile(): void
    {
        $expectedText = 'Aggressive Ponytail #freebandnames';
        $actual = (new SimpleJsonReader($this->getPath('twitter_example_0.json')))->get()->last();
        $this->assertEquals($expectedText, $actual['statuses'][0]['text']);
    }

    public function testCanGetLargeFileWhereIn(): void
    {
        $expectedText = 24012619984051000;
        $actual = (new SimpleJsonReader($this->getPath('twitter_example_0.json')))
            ->get()
            ->where('search_metadata.since_id', $expectedText)
            ->first();

        $this->assertEquals($expectedText, $actual['search_metadata']['since_id']);
    }

    public function testGetWhereName(): void
    {
        $expectedName = 'User 3';
        $user = $this->jsonReader->get()->where('name', '===', $expectedName)->first();
        $this->assertEquals($expectedName, $user['name']);
    }

    public function testGetFile(): void
    {
        $expectedFileName = $this->getBaseName($this->getPath('users.json'));

        $this->assertEquals($expectedFileName, $this->jsonReader->getFile());
    }

    public function testGetFileKeepsTheCaseOfTheName(): void
    {
        $this->assertSame('emptyFile.json', (new SimpleJsonReader($this->getPath('emptyFile.json')))->getFile());
    }

    public function testStreamedContentMatchesFileGetContents(): void
    {
        $path = $this->getPath('users.json');

        $expected = json_decode(file_get_contents($path), true);
        $actual = (new SimpleJsonReader($path))->get()->toArray();

        $this->assertEquals($expected, $actual);
    }

    public function testStreamingUsesLessMemoryThanFileGetContents(): void
    {
        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('large.json');

        $writer = SimpleJsonWriter::create($path);
        for ($i = 0; $i < 5000; $i++) {
            $writer->push([
                'id'    => $i,
                'name'  => "User {$i}",
                'email' => "user{$i}@example.com",
            ]);
        }
        // Force the writer to flush the closing bracket so the file is valid JSON.
        unset($writer);

        // Baseline: decode the whole file into memory at once.
        gc_collect_cycles();
        $before = memory_get_usage();
        $whole = json_decode(file_get_contents($path), true);
        $fileGetContentsUsage = memory_get_usage() - $before;
        $this->assertCount(5000, $whole);
        unset($whole);

        // Streaming: process one item at a time, never holding the full set.
        gc_collect_cycles();
        $before = memory_get_usage();
        $count = 0;
        (new SimpleJsonReader($path))->get()->each(function (array $item) use (&$count) {
            $count++;
        });
        $streamedUsage = memory_get_usage() - $before;

        $this->assertSame(5000, $count);
        $this->assertLessThan($fileGetContentsUsage, $streamedUsage);

        $temporaryDirectory->delete();
    }

    public function testHandlesStructuralCharactersInsideStringValues(): void
    {
        $records = [
            ['id' => 1, 'note' => 'has a } brace and { another, plus [ ] brackets'],
            ['id' => 2, 'note' => 'a "quoted" word and a path C:\\temp\\x'],
            ['id' => 3, 'note' => 'looks like json: {"fake":"object"}'],
            ['id' => 4, 'note' => 'normal'],
        ];

        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('tricky.json');
        file_put_contents($path, json_encode($records));

        $expected = json_decode(file_get_contents($path), true);
        $actual = (new SimpleJsonReader($path))->get()->toArray();

        $this->assertEquals($expected, $actual);
        $this->assertCount(4, $actual);

        $temporaryDirectory->delete();
    }

    public function testHandlesStringWithBracesSpanningAChunkBoundary(): void
    {
        // A single record whose string value is far larger than one read chunk
        // and is full of structural characters, forcing the parser to keep its
        // string state correct across many fread() boundaries.
        $noisy = str_repeat('}{][",\\ ', JsonCollectionStreamReader::CHUNK_SIZE);
        $records = [
            ['id' => 1, 'blob' => $noisy],
            ['id' => 2, 'blob' => 'after the big one'],
        ];

        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('chunky.json');
        file_put_contents($path, json_encode($records));

        $actual = (new SimpleJsonReader($path))->get()->toArray();

        $this->assertEquals(json_decode(file_get_contents($path), true), $actual);
        $this->assertSame($noisy, $actual[0]['blob']);

        $temporaryDirectory->delete();
    }

    public function testCanReadFromAString(): void
    {
        $json = '[{"name":"User 1"},{"name":"User 2"}]';

        $records = SimpleJsonReader::createFromString($json)->get();

        $this->assertEquals(json_decode($json, true), $records->toArray());
        // Re-iterable: a second pass yields the same data.
        $this->assertSame('User 2', $records->last()['name']);
    }

    public function testCanReadFromAStreamResource(): void
    {
        $resource = fopen('php://temp', 'r+b');
        fwrite($resource, '[{"name":"User 1"},{"name":"User 2"}]');

        $records = SimpleJsonReader::createFromResource($resource)->get();

        $this->assertSame(['User 1', 'User 2'], $records->pluck('name')->toArray());
        // The caller keeps ownership of the resource.
        $this->assertTrue(is_resource($resource));

        fclose($resource);
    }

    #[DataProvider('multibyteCharacters')]
    public function testKeepsMultibyteCharactersSplitAcrossAChunkBoundary(string $character): void
    {
        $prefix = '[{"text":"';

        // Place the character so that the boundary falls after each of its bytes.
        for ($bytesBefore = 1; $bytesBefore < strlen($character); $bytesBefore++) {
            $padding = str_repeat('a', JsonCollectionStreamReader::CHUNK_SIZE - strlen($prefix) - $bytesBefore);
            $json = $prefix . $padding . $character . '"},{"text":"' . $character . '"}]';

            $records = SimpleJsonReader::createFromString($json)->get()->all();

            $this->assertSame(
                [['text' => $padding . $character], ['text' => $character]],
                $records,
                "Boundary after byte {$bytesBefore}"
            );
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function multibyteCharacters(): array
    {
        return [
            'accent (2 bytes)' => ['á'],
            'enye (2 bytes)' => ['ñ'],
            'euro sign (3 bytes)' => ['€'],
            'emoji (4 bytes)' => ['😀'],
        ];
    }

    public function testCollectingAFileLargerThanOneChunkKeepsEveryRecord(): void
    {
        $expected = $this->numberedRecords(10000);

        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('many.json');
        file_put_contents($path, json_encode($expected));

        $records = SimpleJsonReader::create($path)->get();

        $this->assertSame($expected, $records->all());
        $this->assertSame($expected, $records->collect()->all());
        $this->assertSame($expected, $records->chunk(300)->flatten(1)->all());

        $temporaryDirectory->delete();
    }

    public function testCollectingALargeStringOrStreamKeepsEveryRecord(): void
    {
        $expected = $this->numberedRecords(1000);
        $json = json_encode($expected);

        $this->assertSame($expected, SimpleJsonReader::createFromString($json)->get()->all());

        $resource = fopen('php://temp', 'r+b');
        fwrite($resource, $json);

        $this->assertSame($expected, SimpleJsonReader::createFromResource($resource)->get()->all());

        fclose($resource);
    }

    /**
     * @param list<mixed> $expected
     */
    #[DataProvider('listShapes')]
    public function testReadsEveryObjectOfTheList(string $json, array $expected): void
    {
        $this->assertSame($expected, SimpleJsonReader::createFromString($json)->get()->all());

        // The same input with each of its bytes at the start of the second chunk.
        for ($offset = 1; $offset < strlen($json); $offset++) {
            $padded = str_repeat(' ', JsonCollectionStreamReader::CHUNK_SIZE - $offset) . $json;

            $this->assertSame(
                $expected,
                SimpleJsonReader::createFromString($padded)->get()->all(),
                "Boundary after byte {$offset}"
            );
        }
    }

    /**
     * @return array<string, array{string, list<mixed>}>
     */
    public static function listShapes(): array
    {
        return [
            'nested lists' => ['[[{"a":1}],[{"a":2}]]', [['a' => 1], ['a' => 2]]],
            'deeper and uneven lists' => ['[[[{"a":1}],[]],{"a":2},[{"a":3},{"a":4}]]', [['a' => 1], ['a' => 2], ['a' => 3], ['a' => 4]]],
            'lists inside records' => ['[{"a":[{"b":1},[2]]},{"a":[]}]', [['a' => [['b' => 1], [2]]], ['a' => []]]],
            'escapes at the end of strings' => ['[{"a":"\\\\"},{"a":"}\\""}]', [['a' => '\\'], ['a' => '}"']]],
            'empty lists' => ['[[],[]]', []],
            'empty list' => [' [ ] ', []],
            'one object' => ['{"a":[1,{"b":2}]}', [['a' => [1, ['b' => 2]]]]],
            'one object per line' => ["{\"a\":1}\n{\"a\":2}\n", [['a' => 1], ['a' => 2]]],
            'spaces everywhere' => [" [ { \"a\" : 1 } , \r\n\t{ \"a\" : 2 } ] \n", [['a' => 1], ['a' => 2]]],
            'only spaces' => [" \n", []],
        ];
    }

    /**
     * @param list<mixed> $before the records that are read before the error
     */
    #[DataProvider('invalidCollections')]
    public function testThrowsWhenTheInputIsNotAValidCollection(string $json, array $before, string $message): void
    {
        for ($offset = 0; $offset < strlen($json); $offset++) {
            $padding = $offset === 0 ? '' : str_repeat(' ', JsonCollectionStreamReader::CHUNK_SIZE - $offset);
            $records = [];
            $error = null;

            try {
                foreach (SimpleJsonReader::createFromString($padding . $json)->get() as $record) {
                    $records[] = $record;
                }
            } catch (InvalidJsonException $e) {
                $error = $e->getMessage();
            }

            $expected = preg_replace_callback(
                '/(?<=offset )\d+/',
                static fn (array $match): string => (string) ($match[0] + strlen($padding)),
                $message
            );

            $this->assertSame($expected, $error, "Boundary after byte {$offset}");
            $this->assertSame($before, $records, "Boundary after byte {$offset}");
        }
    }

    /**
     * @return array<string, array{string, list<mixed>, string}>
     */
    public static function invalidCollections(): array
    {
        return [
            'text' => ['hello', [], 'Invalid JSON: expected a list or an object but found "h" at offset 0.'],
            'not ASCII' => ['ñ', [], 'Invalid JSON: expected a list or an object but found byte 0xC3 at offset 0.'],
            'scalar' => ['42', [], 'Invalid JSON: expected a list or an object but found "4" at offset 0.'],
            'list of numbers' => ['[1,2,3]', [], 'Invalid JSON: expected an object but found "1" at offset 1.'],
            'loose value among objects' => ['[{"a":1},"x",{"a":2}]', [['a' => 1]], 'Invalid JSON: expected an object but found """ at offset 9.'],
            'invalid record' => ['[{"a":1},{"a":x},{"a":2}]', [['a' => 1]], 'Invalid JSON in record 2: Syntax error'],
            'truncated in a record' => ['[{"a":1},{"a":', [['a' => 1]], 'Invalid JSON: expected the rest of the value but the input ended.'],
            'truncated in an escape' => ['[{"a":"\\', [], 'Invalid JSON: expected the rest of the value but the input ended.'],
            'truncated between records' => ['[{"a":1}', [['a' => 1]], 'Invalid JSON: expected "," or "]" but the input ended.'],
            'truncated after a comma' => ['[{"a":1},', [['a' => 1]], 'Invalid JSON: expected an object but the input ended.'],
            'comma at the end' => ['[{"a":1},]', [['a' => 1]], 'Invalid JSON: expected an object but found "]" at offset 9.'],
            'comma at the end of a nested list' => ['[[],]', [], 'Invalid JSON: expected an object but found "]" at offset 4.'],
            'missing comma' => ['[{"a":1}{"a":2}]', [['a' => 1]], 'Invalid JSON: expected "," or "]" but found "{" at offset 8.'],
            'content after the list' => ['[{"a":1}] [{"a":2}]', [['a' => 1]], 'Invalid JSON: expected the end of the JSON but found "[" at offset 10.'],
        ];
    }

    public function testTheErrorKeepsTheOriginalJsonException(): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage('Malformed UTF-8');

        SimpleJsonReader::createFromString("[{\"a\":\"\xff\"}]")->get()->all();
    }

    public function testSkipsTheByteOrderMark(): void
    {
        $this->assertSame([['a' => 1]], SimpleJsonReader::createFromString("\xEF\xBB\xBF[{\"a\":1}]")->get()->all());
    }

    /**
     * @param list<mixed> $expected
     */
    #[DataProvider('wrappedCollections')]
    public function testReadsTheRecordsUnderAKey(string $json, string $path, array $expected): void
    {
        for ($offset = 0; $offset < max(1, strlen($json)); $offset++) {
            $padding = $offset === 0 ? '' : str_repeat(' ', JsonCollectionStreamReader::CHUNK_SIZE - $offset);

            $this->assertSame(
                $expected,
                SimpleJsonReader::createFromString($padding . $json)->at($path)->get()->all(),
                "Boundary after byte {$offset}"
            );
        }
    }

    /**
     * @return array<string, array{string, string, list<mixed>}>
     */
    public static function wrappedCollections(): array
    {
        $records = [['a' => 1], ['a' => 2]];

        return [
            'only key' => ['{"data":[{"a":1},{"a":2}]}', 'data', $records],
            'other keys around' => ['{"n":-1.5e3,"s":"data\":[{","o":{"data":[{"a":9}]},"l":[[{}],"]"],"data":[{"a":1},{"a":2}],"z":null}', 'data', $records],
            'deeper key' => ['{"data":[],"response":{"x":true,"items":[{"a":1},{"a":2}]}}', 'response.items', $records],
            'escaped key' => ['{"a\u00f1o":[{"a":1},{"a":2}]}', 'año', $records],
            'empty list' => ['{"data":[],"other":[{"a":1}]}', 'data', []],
            'one object' => ['{"data":{"a":1},"other":2}', 'data', [['a' => 1]]],
            'empty input' => ['', 'data', []],
        ];
    }

    #[DataProvider('invalidWrappedCollections')]
    public function testThrowsWhenThereAreNoRecordsUnderTheKey(string $json, string $path, string $message): void
    {
        $this->expectException(InvalidJsonException::class);
        $this->expectExceptionMessage($message);

        SimpleJsonReader::createFromString($json)->at($path)->get()->all();
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function invalidWrappedCollections(): array
    {
        return [
            'missing key' => ['{"other":[]}', 'data', 'There is no key "data" in the JSON (looking for "data").'],
            'empty object' => ['{"a":{}}', 'a.b', 'There is no key "b" in the JSON (looking for "a.b").'],
            'list instead of an object' => ['[{"data":[]}]', 'data', 'expected an object with the key "data" but found "["'],
            'value that is not a collection' => ['{"data":null}', 'data', 'expected a list or an object but found "n"'],
            'missing value' => ['{"a":,"data":[]}', 'data', 'expected a value but found ","'],
            'truncated' => ['{"a":1,"data":', 'data', 'expected a value but the input ended'],
            'truncated list' => ['{"data":[{"a":1}', 'data', 'expected "," or "]" but the input ended'],
            'key without quotes' => ['{data:[]}', 'data', 'expected a key but found "d"'],
        ];
    }

    public function testSelectingAKeyDoesNotChangeTheOriginalReader(): void
    {
        $reader = SimpleJsonReader::create($this->getPath('users.json'));
        $reader->at('data');

        $this->assertCount(4, $reader->get());
    }

    public function testSkippingALargeValueDoesNotKeepItInMemory(): void
    {
        $resource = fopen('php://temp/maxmemory:0', 'r+b');
        fwrite($resource, '{"big":[');
        for ($i = 0; $i < 200; $i++) {
            fwrite($resource, '"' . str_repeat('x', 50000) . '",');
        }
        fwrite($resource, '1],"data":[{"a":1}]}');

        memory_reset_peak_usage();
        $before = memory_get_usage();
        $records = SimpleJsonReader::createFromResource($resource)->at('data')->get()->all();

        $this->assertSame([['a' => 1]], $records);
        $this->assertLessThan(2_000_000, memory_get_peak_usage() - $before);

        fclose($resource);
    }

    public function testReadsBackTheListsOfSeveralPushes(): void
    {
        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('pushes.json');

        $writer = SimpleJsonWriter::create($path);
        $writer->push([['id' => 1], ['id' => 2]]);
        $writer->push([['id' => 3]]);
        unset($writer);

        $this->assertSame(
            [['id' => 1], ['id' => 2], ['id' => 3]],
            SimpleJsonReader::create($path)->get()->all()
        );

        $temporaryDirectory->delete();
    }

    public function testReadsRecordsWhenTheRegexEngineGivesUp(): void
    {
        $records = $this->numberedRecords(50);
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');

        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');

        try {
            $actual = SimpleJsonReader::createFromString(json_encode($records))->get()->all();
        } finally {
            ini_set('pcre.jit', $jit);
            ini_set('pcre.backtrack_limit', $limit);
        }

        $this->assertSame($records, $actual);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function numberedRecords(int $count): array
    {
        return array_map(
            static fn (int $id): array => ['id' => $id, 'name' => "User {$id}"],
            range(1, $count)
        );
    }
}
