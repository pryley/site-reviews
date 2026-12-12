<?php

namespace GeminiLabs\SiteReviews\Controllers\Api\Version1\Schema;

use GeminiLabs\SiteReviews\Limits;

/**
 * The schemas of a shortcode's attributes and a form value.
 */
class ArgumentSchema
{
    /**
     * The schema of a shortcode's attributes.
     *
     * @param array<string, array> $properties
     */
    public static function attributes(array $properties = []): array
    {
        return [
            'additionalProperties' => static::value(1, Limits::TEXT_LINE),
            'maxProperties' => Limits::ATTRIBUTES,
            'properties' => $properties,
            'type' => 'object',
        ];
    }

    /**
     * The schema of a form value.
     */
    public static function value(int $depth = 2, int $maxLength = Limits::TEXT): array
    {
        $scalars = [ // order is intentional: "5" and "a,b" stay strings
            'string', 'integer', 'number', 'boolean', 'null',
        ];
        $schema = [
            'maxLength' => $maxLength,
            'type' => $scalars,
        ];
        if ($depth > 0) {
            $nested = static::value($depth - 1, $maxLength);
            $schema['additionalProperties'] = $nested;
            $schema['items'] = $nested;
            $schema['maxItems'] = Limits::ITEMS;
            $schema['maxProperties'] = Limits::PROPERTIES;
            // order is intentional: WordPress reads "5" as a list of one
            $schema['type'] = [...$scalars, 'array', 'object'];
        }
        ksort($schema);
        return $schema;
    }
}
