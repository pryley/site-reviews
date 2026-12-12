<?php

namespace GeminiLabs\SiteReviews\Defaults;

class TutorialDefaults extends AbstractDefaults
{
    public array $casts = [
        'videos' => 'array',
    ];

    protected function defaults(): array
    {
        return [
            'videos' => [],
        ];
    }

    protected function finalize(array $values = []): array
    {
        foreach ($values['videos'] as &$video) {
            $video = glsr(VideoDefaults::class)->call('restrict', $video);
        }
        return $values;
    }
}
