<?php

namespace DiamondDove\SimpleJson\Reader;

use DiamondDove\SimpleJson\Exceptions\InvalidJsonException;

class JsonCollectionStreamReader
{
    public const CHUNK_SIZE = 65536;

    /** @var resource */
    private $resource;

    protected bool $asArray = false;

    /**
     * Whether we opened the resource ourselves and are therefore responsible
     * for closing it. Caller-supplied resources are left open.
     */
    private bool $shouldClose;

    /**
     * @param  resource|string  $source  An open stream resource or a path to a JSON file.
     */
    public function __construct($source, bool $asArray = false)
    {
        $this->asArray = $asArray;

        if (is_resource($source)) {
            $this->resource = $source;
            $this->shouldClose = false;

            return;
        }

        if (!file_exists($source)) {
            throw new \InvalidArgumentException('There is no file at given path');
        }

        $this->resource = fopen($source, 'rb');
        $this->shouldClose = true;
    }

    public static function fromString(string $json, bool $asArray = false): self
    {
        $resource = fopen('php://temp', 'r+b');
        fwrite($resource, $json);

        $reader = new self($resource, $asArray);
        // We created this in-memory stream, so we own it.
        $reader->shouldClose = true;

        return $reader;
    }

    public function close(): void
    {
        if ($this->shouldClose && is_resource($this->resource)) {
            fclose($this->resource);
        }
    }

    /**
     * Yields the records of the collection, which can be:
     *
     * - A list of objects. Nested lists are flattened: [[{"a":1}],[{"a":2}]] gives
     *   two records.
     * - One object, or several in a row without commas (JSON Lines).
     *
     * An empty input has no records.
     *
     * Because the input is read little by little, the records before an error are
     * yielded before the exception is thrown.
     *
     * @param  string|null  $at  Where the collection is, as object keys separated by
     *                           dots, when it is not the whole document. What comes
     *                           after the collection is not read.
     *
     * @return \Generator<int, mixed>
     *
     * @throws InvalidJsonException when the input is not a valid collection
     */
    public function get(?string $at = null): \Generator
    {
        rewind($this->resource);

        $scanner = new JsonStreamScanner($this->resource, self::CHUNK_SIZE);
        $count = 0;

        if ($scanner->peek() === null) {
            return;
        }

        if ($at !== null) {
            $this->moveTo($at, $scanner);
        }

        if ($scanner->peek() === '[') {
            foreach ($this->readList($scanner) as $json) {
                yield $this->decode($json, ++$count);
            }
        } else {
            do {
                if ($scanner->peek() !== '{') {
                    throw $scanner->unexpected('a list or an object');
                }

                yield $this->decode($scanner->takeValue(), ++$count);
            } while ($at === null && $scanner->peek() !== null);
        }

        if ($at === null && $scanner->peek() !== null) {
            throw $scanner->unexpected('the end of the JSON');
        }
    }

    /**
     * Yields the JSON of each object in the list ahead and in the lists inside it.
     *
     * @return \Generator<int, string>
     */
    private function readList(JsonStreamScanner $scanner): \Generator
    {
        $scanner->advance();
        $depth = 1;
        $isEmpty = true;

        while (true) {
            // Fast path. The last object has no comma after it, so it is left for
            // the code below, and so are those that continue in the next chunk.
            foreach ($scanner->takeObjectsBeforeCommas() as $json) {
                $isEmpty = false;

                yield $json;
            }

            $char = $scanner->peek();

            if ($char === '[') {
                $scanner->advance();
                $depth++;
                $isEmpty = true;

                continue;
            }

            if ($char === '{') {
                yield $scanner->takeValue();
            } elseif ($char !== ']' || !$isEmpty) {
                throw $scanner->unexpected('an object');
            }

            while ($scanner->peek() === ']') {
                $scanner->advance();

                if (--$depth === 0) {
                    return;
                }
            }

            if ($scanner->peek() !== ',') {
                throw $scanner->unexpected('"," or "]"');
            }

            $scanner->advance();
            $isEmpty = false;
        }
    }

    /**
     * Moves the scanner to the value under the given keys.
     */
    private function moveTo(string $path, JsonStreamScanner $scanner): void
    {
        foreach (explode('.', $path) as $key) {
            if ($scanner->peek() !== '{') {
                throw $scanner->unexpected("an object with the key \"{$key}\"");
            }

            $scanner->advance();

            if ($scanner->peek() === '}') {
                throw InvalidJsonException::missingKey($key, $path);
            }

            while (true) {
                if ($scanner->peek() !== '"') {
                    throw $scanner->unexpected('a key');
                }

                $current = json_decode($scanner->takeValue());

                if ($scanner->peek() !== ':') {
                    throw $scanner->unexpected('":"');
                }

                $scanner->advance();

                if ($scanner->peek() === null) {
                    throw $scanner->unexpected('a value');
                }

                if ($current === $key) {
                    break;
                }

                $scanner->skipValue();

                if ($scanner->peek() === '}') {
                    throw InvalidJsonException::missingKey($key, $path);
                }

                if ($scanner->peek() !== ',') {
                    throw $scanner->unexpected('"," or "}"');
                }

                $scanner->advance();
            }
        }
    }

    private function decode(string $json, int $number): mixed
    {
        try {
            return json_decode($json, $this->asArray, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw InvalidJsonException::invalidRecord($number, $e);
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
