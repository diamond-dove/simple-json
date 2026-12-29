<?php

namespace DiamondDove\SimpleJson;

use Closure;
use DiamondDove\SimpleJson\Reader\JsonCollectionStreamReader;
use DiamondDove\SimpleJson\Traits\PathHandle;
use Illuminate\Support\LazyCollection;

final class SimpleJsonReader
{
    use PathHandle;

    /** @var Closure(?string): LazyCollection<int, mixed> */
    protected Closure $source;

    protected ?string $at = null;

    protected string $file;

    public static function create(string $path): self
    {
        return new static($path);
    }

    public function __construct(string $path)
    {
        if (!file_exists($path)) {
            throw new \InvalidArgumentException('There is no file at given path');
        }

        $this->file = $this->getBaseName($path);

        // A fresh reader per get() keeps the collection re-iterable and closes
        // the file handle as soon as iteration is done. LazyCollection requires a
        // generator *function*, not a bare generator, hence the inner closure.
        $this->source = fn (?string $at): LazyCollection => LazyCollection::make(
            static function () use ($path, $at) {
                yield from (new JsonCollectionStreamReader($path, asArray: true))->get($at);
            }
        );
    }

    /**
     * Read a JSON collection held entirely in a string.
     */
    public static function createFromString(string $json): self
    {
        return static::fromStreamReader(
            JsonCollectionStreamReader::fromString($json, asArray: true),
            'string'
        );
    }

    /**
     * Read a JSON collection from an already-open stream resource. The caller
     * keeps ownership of the resource and is responsible for closing it.
     *
     * @param  resource  $resource
     */
    public static function createFromResource($resource, string $file = 'resource'): self
    {
        return static::fromStreamReader(
            new JsonCollectionStreamReader($resource, asArray: true),
            $file
        );
    }

    public function getFile(): string
    {
        return $this->file;
    }

    /**
     * Read the records under a key instead of the whole document, for JSON such as
     * {"data": [...]}. Separate the keys with dots to go deeper: "response.items".
     */
    public function at(string $path): self
    {
        $reader = clone $this;
        $reader->at = $path;

        return $reader;
    }

    /**
     * The input is read while iterating, so that is when errors are thrown.
     *
     * @return LazyCollection<int, mixed>
     *
     * @throws Exceptions\InvalidJsonException while iterating, when the JSON is not valid
     */
    public function get(): LazyCollection
    {
        return ($this->source)($this->at);
    }

    private static function fromStreamReader(JsonCollectionStreamReader $reader, string $file): self
    {
        $instance = (new \ReflectionClass(static::class))->newInstanceWithoutConstructor();
        $instance->file = $file;
        // Hold the reader in the closure so the underlying stream lives as long
        // as this SimpleJsonReader does; get() rewinds it, so it stays re-iterable.
        $instance->source = fn (?string $at): LazyCollection => LazyCollection::make(
            static function () use ($reader, $at) {
                yield from $reader->get($at);
            }
        );

        return $instance;
    }
}
