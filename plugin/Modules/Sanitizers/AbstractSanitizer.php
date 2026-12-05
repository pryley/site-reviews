<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

abstract class AbstractSanitizer
{
    public array $args;
    public $value;
    public array $values;

    public function __construct($value, array $args = [], array $values = [])
    {
        $this->args = array_pad($args, 2, ''); // minimum of 2 args
        $this->value = $value;
        $this->values = $values;
    }

    /**
     * If the value runs past its allowed limit.
     */
    public function isOverLimit(): bool
    {
        return false;
    }
}
