<?php

namespace GeminiLabs\SiteReviews\Compat\Concerns;

/**
 * Lets a callback read the values of an object as it did when the hook passed an array.
 * The values can't be changed.
 */
trait ReadsAsArray
{
    /**
     * @param mixed $offset
     */
    public function offsetExists($offset): bool
    {
        return isset($this->toArray()[$offset]);
    }

    /**
     * @param mixed $offset
     *
     * @return mixed
     */
    #[\ReturnTypeWillChange]
    public function offsetGet($offset)
    {
        return $this->toArray()[$offset] ?? null;
    }

    /**
     * @param mixed $offset
     * @param mixed $value
     */
    public function offsetSet($offset, $value): void
    {
    }

    /**
     * @param mixed $offset
     */
    public function offsetUnset($offset): void
    {
    }

    abstract public function toArray(): array;
}
