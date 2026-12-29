<?php

namespace DiamondDove\SimpleJson;

use DiamondDove\SimpleJson\Traits\PathHandle;
use Illuminate\Support\LazyCollection;

final class SimpleJsonDB implements ReaderInterface
{
    use PathHandle;
    protected JsonDb $jsonDB;
    protected string $file;
    protected string $column;

    public static function create(string $path): self
    {
        return new static($path);
    }

    public function __construct(string $path)
    {
        $dir = $this->getDirName($path);
        $this->jsonDB = new JsonDb($dir);
        $this->file = $this->getBaseName($path);
        $this->column = '*';
    }

    public function select(string $column): self
    {
        $this->column = $column;
        return $this;
    }

    public function from(string $path): self
    {
        $this->file = $path;
        return $this;
    }

    /**
     * @return LazyCollection<int, mixed>
     *
     * @throws Exceptions\InvalidJsonException while iterating, when the JSON is not valid
     */
    public function get(): LazyCollection
    {
        return LazyCollection::make($this->jsonDB->from($this->file)->get());
    }
}
