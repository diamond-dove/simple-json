<?php

namespace DiamondDove\SimpleJson\Writer;

use DiamondDove\SimpleJson\Exceptions\JsonEncodingException;
use DiamondDove\SimpleJson\Traits\PathHandle;

class JsonWriter implements WriterInterface
{
    use PathHandle;

    protected JsonCollectionStreamWriter $writer;

    public function __construct(string  $path)
    {
        $this->writer = new JsonCollectionStreamWriter($path);
    }

    /**
     * @param  object|array<array-key, mixed>  $record
     *
     * @throws JsonEncodingException when the record has no JSON representation
     */
    public function push(object|array $record): bool
    {
        try {
            $this->writer->push($record);

            return true;
        } catch (JsonEncodingException $e) {
            // Bad data, not a failed write: the caller must hear about it.
            throw $e;
        } catch (\Throwable) {
            return false;
        }
    }
}
