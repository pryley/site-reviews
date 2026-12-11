<?php

namespace GeminiLabs\SiteReviews\Modules\Html;

use GeminiLabs\SiteReviews\Defaults\TemplateTagsArgsDefaults;
use GeminiLabs\SiteReviews\Defaults\TemplateTagsDefaults;
use GeminiLabs\SiteReviews\Helper;
use GeminiLabs\SiteReviews\Helpers\Cast;
use GeminiLabs\SiteReviews\Helpers\Str;
use GeminiLabs\SiteReviews\Modules\Date;
use GeminiLabs\SiteReviews\Modules\Rating;
use GeminiLabs\SiteReviews\Modules\Sanitizer;
use GeminiLabs\SiteReviews\Review;

class TemplateTags
{
    /** @var string[] the tags whose value is markup */
    public const HTML_TAGS = [
        'review_assigned_links',
        'review_link',
        'review_response',
    ];

    /** @var string[] the tags whose value is typed text */
    public const TEXT_TAGS = [
        'review_assigned_posts',
        'review_assigned_terms',
        'review_assigned_users',
        'review_author',
        'review_categories',
        'review_content',
        'review_response',
        'review_title',
    ];

    /**
     * The title and the address of each post the review is assigned to, keyed by post id.
     *
     * @return array<int, array{title: string, url: string}>
     */
    public function assignedLinks(Review $review): array
    {
        $links = [];
        foreach ($review->assignedPosts() as $post) {
            $title = trim(wp_scrub_utf8(get_the_title($post->ID))); // a filter can cut a title by bytes
            $links[$post->ID] = [
                'title' => (string) ($title ?: $post->post_name ?: $post->ID),
                'url' => (string) get_the_permalink($post->ID),
            ];
        }
        return $links;
    }

    public function filteredTags(array $args = []): array
    {
        $args = glsr(TemplateTagsArgsDefaults::class)->restrict($args);
        $tags = glsr(TemplateTagsDefaults::class)->defaults();
        if (!empty($args['exclude'])) {
            $tags = array_diff_key($tags, array_flip($args['exclude']));
        }
        if (!empty($args['include'])) {
            $tags = array_intersect_key($tags, array_flip($args['include']));
        }
        if (!empty($args['insert'])) {
            $tags = array_merge($tags, $args['insert']);
        }
        ksort($tags);
        return $tags;
    }

    public function listTags(array $args = []): string
    {
        $tags = array_keys($this->filteredTags($args));
        array_walk($tags, function (&$tag) {
            $tag = sprintf('<li><code>{%s}</code></li>', $tag);
        });
        return sprintf('<ul>%s</ul>', implode('', $tags));
    }

    public function tagAdminEmail(): string
    {
        return Cast::toString(get_bloginfo('admin_email'));
    }

    public function tagApproveUrl(Review $review): string
    {
        return $review->approveUrl();
    }

    public function tagEditUrl(Review $review): string
    {
        return $review->editUrl();
    }

    public function tagReviewAssignedLinks(Review $review, string $format = '<a href="%s">%s</a>'): string
    {
        $isHtml = '<a href="%s">%s</a>' === $format; // a chat format passes the address as text
        $links = [];
        foreach ($this->assignedLinks($review) as $postId => $link) {
            $links[$postId] = sprintf($format, $isHtml ? esc_url($link['url']) : $link['url'], $link['title']);
        }
        return Str::naturalJoin($links);
    }

    public function tagReviewAssignedPosts(Review $review): string
    {
        $posts = $review->assignedPosts();
        $titles = array_map(
            fn ($title) => trim($title) ?: __('(no title)', 'site-reviews'),
            wp_list_pluck($posts, 'post_title', 'ID')
        );
        return Str::naturalJoin($titles);
    }

    public function tagReviewAssignedTerms(Review $review): string
    {
        $terms = $review->assignedTerms();
        $names = array_filter(wp_list_pluck($terms, 'name', 'term_taxonomy_id'));
        return Str::naturalJoin($names);
    }

    public function tagReviewAssignedUsers(Review $review): string
    {
        $names = array_map(
            fn ($user) => glsr(Sanitizer::class)->sanitizeUserName($user),
            $review->assignedUsers()
        );
        return Str::naturalJoin($names);
    }

    public function tagReviewAuthor(Review $review): string
    {
        return $review->author();
    }

    public function tagReviewCategories(Review $review): string
    {
        return $this->tagReviewAssignedTerms($review);
    }

    public function tagReviewContent(Review $review): string
    {
        return (string) $review->content;
    }

    public function tagReviewEmail(Review $review): string
    {
        return (string) $review->email;
    }

    public function tagReviewId(Review $review): string
    {
        return (string) $review->ID;
    }

    public function tagReviewIp(Review $review): string
    {
        return (string) $review->ip_address;
    }

    public function tagReviewLink(Review $review): string // @compat v6
    {
        return glsr(Builder::class)->a([
            'href' => $review->editUrl(),
            'text' => _x('View the review in WordPress &rarr;', 'admin-text', 'site-reviews'),
        ]);
    }

    public function tagReviewRating(Review $review): string
    {
        return Cast::toString($review->rating);
    }

    public function tagReviewResponse(Review $review): string
    {
        return glsr(Sanitizer::class)->sanitizeTextHtml($review->response, 'a');
    }

    public function tagReviewStars(Review $review): string
    {
        $full = str_repeat('★', $review->rating);
        $empty = str_repeat('☆', Rating::max() - $review->rating);
        return $full.$empty;
    }

    public function tagReviewTitle(Review $review): string
    {
        return (string) $review->title;
    }

    public function tags(Review $review, array $args = []): array
    {
        $args = glsr(TemplateTagsArgsDefaults::class)->restrict($args);
        $tags = [];
        foreach (array_keys($this->filteredTags($args)) as $tag) {
            $value = '';
            $method = Helper::buildMethodName('tag', $tag);
            if (method_exists($this, $method)) {
                $value = Cast::toString(call_user_func([$this, $method], $review));
            }
            $value = $this->normalize($value, $tag, $args);
            $tags[$tag] = glsr()->filterString("notification/tag/{$tag}", $value, $review, $args);
        }
        if (array_key_exists('edit_url', $tags)) {
            $tags['review_link'] = glsr(Builder::class)->a([ // @compat v6
                'href' => esc_url($tags['edit_url']),
                'text' => __('Edit Review', 'site-reviews'),
            ]);
        }
        return $tags;
    }

    public function tagSiteTitle(): string
    {
        return esc_html(Cast::toString(get_bloginfo('name'))); // the name is stored encoded; esc_html() doesn't encode an entity again
    }

    public function tagSiteUrl(): string
    {
        return Cast::toString(get_bloginfo('url'));
    }

    public function tagVerifiedDate(Review $review): string
    {
        $timestamp = $review->meta()->_verified_on;
        return glsr(Date::class)->isTimestamp($timestamp)
            ? glsr(Date::class)->localized($timestamp)
            : '';
    }

    public function tagVerifyUrl(Review $review): string
    {
        return $review->verifyUrl();
    }

    /**
     * The value curled if its tag holds typed text and escaped unless its tag holds markup.
     */
    protected function normalize(string $value, string $tag, array $args): string
    {
        if (!$args['normalize']) {
            return $value;
        }
        if (in_array($tag, static::TEXT_TAGS, true)) {
            $value = wptexturize($value); // do this before esc_html()
        }
        if (in_array($tag, static::HTML_TAGS, true)) {
            return $value;
        }
        return esc_html($value);
    }
}
