<?php

namespace DiamondDove\SimpleJson;

use DiamondDove\SimpleJson\Reader\JsonCollectionStreamReader;

class JsonDb
{
    public string $file;
    protected string $dir;

    protected bool $asArray = true;

    public function __construct(string $dir)
    {
        $this->dir = $dir;
    }

    public function toObject(): void
    {
        $this->asArray = false;
    }

    public function from(string $file): self
    {
        // The .json extension is optional.
        $name = str_ends_with(strtolower($file), '.json') ? $file : "{$file}.json";
        $this->file = "{$this->dir}/{$name}";

        return $this;
    }

    /**
     * @return \Closure(): \Generator<int, mixed>
     */
    public function get(): \Closure
    {
        return function () {
            foreach ((new JsonCollectionStreamReader($this->file, $this->asArray))->get() as $item) {
                yield $item;
            }
        };
    }
}
