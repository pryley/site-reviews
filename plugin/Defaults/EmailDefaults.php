<?php

namespace GeminiLabs\SiteReviews\Defaults;

use GeminiLabs\SiteReviews\Helpers\Arr;

class EmailDefaults extends AbstractDefaults
{
    public array $mapped = [
        'to' => 'recipients',
    ];

    public array $sanitize = [
        'after' => 'text-template',
        'attachments' => 'array-consolidate',
        'before' => 'text-template',
        'message' => 'text-template',
        'recipients' => 'array-string',
        'subject' => 'text',
        'template' => 'slug',
        'template-tags' => 'array-consolidate',
    ];

    protected function defaults(): array
    {
        return [
            'after' => '',
            'attachments' => [],
            'bcc' => '',
            'before' => '',
            'cc' => '',
            'from' => '',
            'message' => '',
            'recipients' => [],
            'reply-to' => '',
            'subject' => '',
            'template' => 'default',
            'template-tags' => [],
        ];
    }

    protected function finalize(array $values = []): array
    {
        $values['recipients'] = Arr::removeEmptyValues($values['recipients']);
        return $values;
    }

    protected function normalize(array $values = []): array
    {
        if (empty($values['from'])) {
            $email = sanitize_email(glsr_get_option('general.notification_from', null, 'string'));
            if (empty($email)) {
                $email = get_bloginfo('admin_email');
            }
            // @phpstan-ignore siteReviews.decodedText (the site's title, for the From header)
            $from = wp_specialchars_decode(get_bloginfo('name'), \ENT_QUOTES);
            $from = str_replace(['<', '>', "\r", "\n"], '', $from); // these break the From header
            $values['from'] = sprintf('%s <%s>', $from, $email);
        }
        if (empty($values['reply-to'])) {
            $values['reply-to'] = $values['from'];
        }
        return parent::normalize($values);
    }
}
