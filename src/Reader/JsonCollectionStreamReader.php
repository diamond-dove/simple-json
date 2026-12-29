<?php

namespace DiamondDove\SimpleJson\Reader;

class JsonCollectionStreamReader
{
    public const CHUNK_SIZE = 65536;
    protected const START_OF_COLLECTION = '[';
    protected const END_OF_COLLECTION = ']';
    protected const START_OF_ITEM = '{';
    protected const END_OF_ITEM = '}';
    protected const STRING_DELIMITER = '"';
    protected const ESCAPE = '\\';

    /**
     * One complete object right at the current offset, after optional separators.
     * Strings are skipped as a whole, and nested objects through recursion. The
     * possessive quantifiers keep it from backtracking on an incomplete object.
     */
    private const COMPLETE_ITEM = '/\G[\s,]*+(\{(?:[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+"|(?1))*+\})/s';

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
     * Yields every object that is not inside another object, at any depth of
     * nested lists: [[{"a":1}],[{"a":2}]] gives two records.
     *
     * Bytes are compared, not characters: every structural character is ASCII, and
     * UTF-8 never uses ASCII bytes inside a multibyte sequence, so a chunk may end
     * in the middle of a character.
     *
     * @return \Generator<int, mixed>
     */
    public function get(): \Generator
    {
        rewind($this->resource);

        $buffer = '';
        $position = 0;
        $itemStart = 0;
        $objectDepth = 0;
        $listDepth = 0;
        $inString = false;

        while (!feof($this->resource)) {
            // Drop what was already read, except for an item still in progress. The
            // scan resumes at $position, so no byte of a large item is scanned again.
            $keepFrom = $objectDepth > 0 ? $itemStart : $position;
            $buffer = substr($buffer, $keepFrom) . fread($this->resource, self::CHUNK_SIZE);
            $position -= $keepFrom;
            $itemStart = 0;
            $length = strlen($buffer);
            $canMatchItems = true;

            while ($position < $length) {
                // Fast path: take all the complete items that follow in one go.
                if ($canMatchItems && $objectDepth === 0 && !$inString) {
                    $matched = preg_match_all(self::COMPLETE_ITEM, $buffer, $matches, PREG_PATTERN_ORDER, $position);

                    // PCRE gives up on extreme nesting: scan the rest of this chunk.
                    $canMatchItems = $matched !== false;

                    if ($matched > 0) {
                        $position += strlen(implode('', $matches[0]));

                        foreach ($matches[1] as $item) {
                            yield json_decode($item, $this->asArray);
                        }
                    }
                }

                // Slow path: anything else, such as lists, loose values and items
                // that continue in the next chunk. Stops after each complete item.
                while ($position < $length) {
                    if ($inString) {
                        $position += strcspn($buffer, self::STRING_DELIMITER . self::ESCAPE, $position);

                        if ($position >= $length) {
                            break;
                        }

                        if ($buffer[$position] === self::ESCAPE) {
                            // The escaped character is in the next chunk.
                            if ($position + 1 >= $length) {
                                break 2;
                            }

                            $position += 2;
                            continue;
                        }

                        $inString = false;
                        $position++;
                        continue;
                    }

                    $position += strcspn($buffer, $objectDepth > 0 ? '"{}' : '"{[]', $position);

                    if ($position >= $length) {
                        break;
                    }

                    $char = $buffer[$position++];

                    if ($char === self::STRING_DELIMITER) {
                        $inString = true;
                    } elseif ($char === self::START_OF_ITEM) {
                        if ($objectDepth++ === 0) {
                            $itemStart = $position - 1;
                        }
                    } elseif ($char === self::END_OF_ITEM) {
                        if (--$objectDepth === 0) {
                            yield json_decode(
                                substr($buffer, $itemStart, $position - $itemStart),
                                $this->asArray
                            );

                            break;
                        }
                    } elseif ($char === self::START_OF_COLLECTION) {
                        $listDepth++;

                        break;
                    } elseif (--$listDepth <= 0) {
                        // The root list is closed: ignore whatever follows it.
                        return;
                    }
                }
            }
        }
    }

    public function __destruct()
    {
        $this->close();
    }
}
