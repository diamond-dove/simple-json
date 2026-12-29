<?php

namespace DiamondDove\SimpleJson\Writer;

interface WriterInterface
{
    /**
     * @param  object|array<array-key, mixed>  $record
     *
     * @throws \DiamondDove\SimpleJson\Exceptions\JsonEncodingException when the record has no JSON representation
     */
    public function push(object|array $record): bool;
}
