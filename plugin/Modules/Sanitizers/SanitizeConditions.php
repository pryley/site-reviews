<?php

namespace GeminiLabs\SiteReviews\Modules\Sanitizers;

use GeminiLabs\SiteReviews\Limits;

/**
 * The display conditions of a field: the array that the form editor stores
 * or the string of a form config ("all|name:operator:value").
 */
class SanitizeConditions extends AbstractSanitizer
{
    public const MAX_ITEMS = Limits::SANITIZER_CONDITIONS_ITEMS;
    public const MAX_LENGTH = Limits::SANITIZER_CONDITIONS; // the characters of all conditions

    /**
     * @return string|array
     */
    public function run()
    {
        if (!is_array($this->value)) {
            return (new SanitizeText($this->value))->run();
        }
        $sanitizeText = fn ($value) => (new SanitizeText($value))->run();
        $conditions = array_filter((array) ($this->value['conditions'] ?? []), 'is_array');
        $conditions = array_slice($conditions, 0, static::MAX_ITEMS);
        $sanitized = [];
        $total = 0;
        foreach ($conditions as $condition) {
            $condition = [
                'name' => $sanitizeText($condition['name'] ?? ''),
                'operator' => $sanitizeText($condition['operator'] ?? ''),
                'value' => $sanitizeText($condition['value'] ?? ''),
            ];
            $total += mb_strlen(implode('', $condition), 'UTF-8');
            if ($total > static::MAX_LENGTH) {
                break; // end the array at the allowed limit
            }
            $sanitized[] = $condition;
        }
        return [
            'criteria' => $sanitizeText($this->value['criteria'] ?? 'always'),
            'conditions' => $sanitized,
        ];
    }
}
