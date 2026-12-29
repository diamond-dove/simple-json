<?php

namespace DiamondDove\SimpleJson\Tests;

use DiamondDove\SimpleJson\Exceptions\JsonEncodingException;
use DiamondDove\SimpleJson\SimpleJsonWriter;
use DiamondDove\SimpleJson\Writer\JsonCollectionStreamWriter;
use DiamondDove\SimpleJson\Writer\JsonWriter;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Snapshots\MatchesSnapshots;
use Spatie\TemporaryDirectory\TemporaryDirectory;

class SimpleJsonWriterTest extends TestCase
{
    use MatchesSnapshots;

    private string $pathToJson;

    public function setUp(): void
    {
        parent::setUp();

        $temporaryDirectory = new TemporaryDirectory(__DIR__ . '/temp');
        $temporaryDirectory->delete();
        $this->pathToJson = $temporaryDirectory->path('test.json');
    }

    public function testCanInsertRecords(): void
    {
        SimpleJsonWriter::create($this->pathToJson)
                        ->push([
                            'first_name' => 'john',
                            'last_name'  => 'Doe',
                        ]);

        $this->assertMatchesFileSnapshot($this->pathToJson);
    }

    public function testCanInsertMultiRecords(): void
    {
        SimpleJsonWriter::create($this->pathToJson)
                        ->push([
                            'name'  => 'Thomas',
                            'state' => 'Nigeria',
                            'age'   => 22,
                        ])
                        ->push([
                            'name'  => 'Luis',
                            'state' => 'Nigeria',
                            'age'   => 32,
                        ]);

        $this->assertMatchesFileSnapshot($this->pathToJson);
    }

    public function testPushReturnsFalseWhenTheUnderlyingWriteFails(): void
    {
        $writer = new JsonWriter($this->pathToJson);

        // Simulate a write that blows up mid-insert (e.g. a full disk).
        $failingStreamWriter = new class ($this->pathToJson) extends JsonCollectionStreamWriter {
            public function push(object|array $item): void
            {
                throw new \RuntimeException('write failed');
            }
        };

        $property = new \ReflectionProperty(JsonWriter::class, 'writer');
        $property->setValue($writer, $failingStreamWriter);

        $this->assertFalse($writer->push(['first_name' => 'john']));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    #[DataProvider('unencodableRecords')]
    public function testPushThrowsAndKeepsTheFileValidWhenARecordCannotBeEncoded(array $record): void
    {
        $writer = SimpleJsonWriter::create($this->pathToJson);

        try {
            // Rejected as the first record, and again between two valid ones.
            foreach ([$record, ['id' => 1], $record, ['id' => 2]] as $item) {
                try {
                    $writer->push($item);
                    $this->assertNotSame($record, $item, 'Expected push() to throw.');
                } catch (JsonEncodingException $e) {
                    $this->assertSame($record, $item);
                    $this->assertInstanceOf(\JsonException::class, $e->getPrevious());
                }
            }
        } finally {
            // The closing bracket is written when the writer is destroyed.
            unset($writer);
        }

        $this->assertSame('[{"id":1},{"id":2}]', file_get_contents($this->pathToJson));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unencodableRecords(): array
    {
        return [
            'invalid UTF-8' => [['name' => "Jos\xE9"]],
            'infinite number' => [['total' => INF]],
        ];
    }
}
