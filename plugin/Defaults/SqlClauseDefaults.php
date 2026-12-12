<?php

namespace GeminiLabs\SiteReviews\Defaults;

class SqlClauseDefaults extends AbstractDefaults
{
    public array $casts = [
        'clauses' => 'array',
        'replace' => 'bool',
    ];

    protected function defaults(): array
    {
        return [
            'clauses' => [],
            'replace' => true,
        ];
    }

    protected function finalize(array $values = []): array
    {
        $clauses = array_map('trim', array_filter($values['clauses'], 'is_string'));
        $values['clauses'] = array_values(array_unique($clauses));
        return $values;
    }
}
