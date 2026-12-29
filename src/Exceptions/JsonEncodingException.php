<?php

namespace DiamondDove\SimpleJson\Exceptions;

/**
 * Raised when a record cannot be written because it has no JSON representation,
 * for example a string with invalid UTF-8 or an infinite number. Nothing is
 * written for that record, so the file stays valid and the writer stays usable.
 */
final class JsonEncodingException extends \RuntimeException implements JsonException
{
    public static function forRecord(\JsonException $previous): self
    {
        return new self(
            "Cannot encode the record as JSON: {$previous->getMessage()}",
            0,
            $previous,
        );
    }
}
