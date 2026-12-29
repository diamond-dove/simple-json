<?php

namespace DiamondDove\SimpleJson\Reader;

use DiamondDove\SimpleJson\Exceptions\InvalidJsonException;

/**
 * Moves through a JSON stream value by value, holding only the chunk being read
 * and the value in progress.
 *
 * It compares bytes, not characters: every structural character is ASCII, and
 * UTF-8 never uses ASCII bytes inside a multibyte sequence, so a chunk may end in
 * the middle of a character.
 *
 * @internal
 */
final class JsonStreamScanner
{
    private const WHITESPACE = " \t\r\n";
    private const BYTE_ORDER_MARK = "\xEF\xBB\xBF";

    /**
     * One complete object and the comma after it, right at the current offset.
     * Strings are skipped as a whole, and nested objects through recursion. The
     * possessive quantifiers keep it from backtracking on an incomplete object.
     */
    private const OBJECT_AND_COMMA = '/\G[ \t\r\n]*+(\{(?:[^{}"]++|"(?:[^"\\\\]++|\\\\.)*+"|(?1))*+\})[ \t\r\n]*+,/s';

    /** @var resource */
    private $resource;

    /** @var positive-int */
    private int $chunkSize;

    private string $buffer = '';

    private int $position = 0;

    /** How many bytes were dropped from the start of the buffer. */
    private int $dropped = 0;

    /** Where the value in progress starts, if its bytes must be kept. */
    private ?int $valueStart = null;

    private bool $canMatchObjects = true;

    /**
     * @param  resource  $resource
     * @param  positive-int  $chunkSize
     */
    public function __construct($resource, int $chunkSize)
    {
        $this->resource = $resource;
        $this->chunkSize = $chunkSize;

        do {
            $hasMore = $this->readChunk();
        } while ($hasMore && strlen($this->buffer) < strlen(self::BYTE_ORDER_MARK));

        if (str_starts_with($this->buffer, self::BYTE_ORDER_MARK)) {
            $this->position = strlen(self::BYTE_ORDER_MARK);
        }
    }

    /**
     * The next character that is not whitespace, without consuming it, or null at
     * the end of the stream.
     *
     * @phpstan-impure
     */
    public function peek(): ?string
    {
        do {
            $this->position += strspn($this->buffer, self::WHITESPACE, $this->position);

            if ($this->position < strlen($this->buffer)) {
                return $this->buffer[$this->position];
            }
        } while ($this->readChunk());

        return null;
    }

    /**
     * Consumes the character returned by peek().
     */
    public function advance(): void
    {
        $this->position++;
    }

    /**
     * Consumes, in one go, the objects ahead that are complete in the current chunk
     * and followed by a comma. Returns none when there is anything else ahead.
     *
     * @return list<string>
     */
    public function takeObjectsBeforeCommas(): array
    {
        if (!$this->canMatchObjects) {
            return [];
        }

        $matched = preg_match_all(self::OBJECT_AND_COMMA, $this->buffer, $matches, PREG_PATTERN_ORDER, $this->position);

        if ($matched === false) {
            // PCRE gives up on extreme nesting: go one by one in this chunk.
            $this->canMatchObjects = false;

            return [];
        }

        $this->position += strlen(implode('', $matches[0]));

        return $matches[1];
    }

    /**
     * Consumes the value ahead and returns its JSON.
     */
    public function takeValue(): string
    {
        $this->valueStart = $this->position;
        $this->skipValue();
        $json = substr($this->buffer, $this->valueStart, $this->position - $this->valueStart);
        $this->valueStart = null;

        return $json;
    }

    /**
     * Consumes the value ahead without keeping it in memory. Its contents are not
     * validated.
     */
    public function skipValue(): void
    {
        $first = $this->buffer[$this->position];

        if ($first === '"') {
            $this->position++;
            $this->skipRestOfString();

            return;
        }

        if ($first !== '{' && $first !== '[') {
            if (str_contains(',:}]', $first)) {
                throw $this->unexpected('a value');
            }

            do {
                $this->position += strcspn($this->buffer, self::WHITESPACE . ',:"{}[]', $this->position);
            } while ($this->position >= strlen($this->buffer) && $this->readChunk());

            return;
        }

        $this->position++;
        $depth = 1;

        while ($depth > 0) {
            $this->position += strcspn($this->buffer, '"{}[]', $this->position);

            if ($this->position >= strlen($this->buffer)) {
                $this->readChunkOrFail();
                continue;
            }

            $char = $this->buffer[$this->position++];

            if ($char === '"') {
                $this->skipRestOfString();
            } elseif ($char === '{' || $char === '[') {
                $depth++;
            } else {
                $depth--;
            }
        }
    }

    public function unexpected(string $expected): InvalidJsonException
    {
        $char = $this->peek();

        if ($char === null) {
            return InvalidJsonException::unexpectedEnd($expected);
        }

        return InvalidJsonException::unexpectedCharacter($char, $this->dropped + $this->position, $expected);
    }

    private function skipRestOfString(): void
    {
        while (true) {
            $this->position += strcspn($this->buffer, '"\\', $this->position);

            if ($this->position >= strlen($this->buffer)) {
                $this->readChunkOrFail();
                continue;
            }

            if ($this->buffer[$this->position] === '"') {
                $this->position++;

                return;
            }

            // Skip the backslash and the character it escapes, which may be in the
            // next chunk.
            if ($this->position + 1 >= strlen($this->buffer)) {
                $this->readChunkOrFail();
            }

            $this->position += 2;
        }
    }

    private function readChunkOrFail(): void
    {
        if (!$this->readChunk()) {
            throw InvalidJsonException::unexpectedEnd('the rest of the value');
        }
    }

    /**
     * Appends the next chunk to the buffer, dropping what is no longer needed.
     */
    private function readChunk(): bool
    {
        do {
            if (feof($this->resource)) {
                return false;
            }

            $chunk = fread($this->resource, $this->chunkSize);

            if ($chunk === false) {
                return false;
            }
        } while ($chunk === '');

        $keepFrom = $this->valueStart ?? $this->position;

        if ($keepFrom > 0) {
            $this->buffer = substr($this->buffer, $keepFrom);
            $this->position -= $keepFrom;
            $this->dropped += $keepFrom;
            $this->valueStart = $this->valueStart === null ? null : 0;
        }

        $this->buffer .= $chunk;
        $this->canMatchObjects = true;

        return true;
    }
}
