<?php

namespace DiamondDove\SimpleJson\Tests;

use DiamondDove\SimpleJson\SimpleJsonDB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\TemporaryDirectory\TemporaryDirectory;

class JsonDbTest extends TestCase
{
    public function testItReadsRecordsFromAFile(): void
    {
        $records = SimpleJsonDB::create($this->getPath('users.json'))->get();

        $this->assertCount(4, $records);
        $this->assertSame('User 1', $records->first()['name']);
    }

    public function testItReturnsAnEmptyCollectionForAnEmptyFile(): void
    {
        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        $path = $temporaryDirectory->path('empty.json');
        file_put_contents($path, '');

        $records = SimpleJsonDB::create($path)->get();

        $this->assertTrue($records->isEmpty());

        $temporaryDirectory->delete();
    }

    #[DataProvider('caseSensitivePaths')]
    public function testItKeepsTheCaseOfThePath(string $file, string $pathToOpen): void
    {
        $temporaryDirectory = (new TemporaryDirectory(__DIR__ . '/temp'))->empty();
        file_put_contents($temporaryDirectory->path($file), '[{"id":1}]');

        $records = SimpleJsonDB::create($temporaryDirectory->path($pathToOpen))->get();

        $this->assertSame([['id' => 1]], $records->all());

        $temporaryDirectory->delete();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function caseSensitivePaths(): array
    {
        return [
            'directory' => ['MyFolder/users.json', 'MyFolder/users.json'],
            'file name' => ['Users.json', 'Users.json'],
            'extension' => ['USERS.JSON', 'USERS.JSON'],
            'without extension' => ['Users.json', 'Users'],
            '".json" inside the name' => ['users.json.backup.json', 'users.json.backup.json'],
        ];
    }
}
