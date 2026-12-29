<?php

namespace DiamondDove\SimpleJson\Exceptions;

final class InvalidJsonException extends \RuntimeException implements JsonException
{
    public static function unexpectedCharacter(string $character, int $offset, string $expected): self
    {
        // A lone byte of a multibyte character would make the message invalid UTF-8.
        $printable = preg_match('/^[\x21-\x7E]$/', $character) === 1
            ? "\"{$character}\""
            : sprintf('byte 0x%02X', ord($character));

        return new self("Invalid JSON: expected {$expected} but found {$printable} at offset {$offset}.");
    }

    public static function unexpectedEnd(string $expected): self
    {
        return new self("Invalid JSON: expected {$expected} but the input ended.");
    }

    public static function invalidRecord(int $number, \JsonException $previous): self
    {
        return new self("Invalid JSON in record {$number}: {$previous->getMessage()}", 0, $previous);
    }

    public static function missingKey(string $key, string $path): self
    {
        return new self("There is no key \"{$key}\" in the JSON (looking for \"{$path}\").");
    }
}
