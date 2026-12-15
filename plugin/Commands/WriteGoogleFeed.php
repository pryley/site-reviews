<?php

namespace GeminiLabs\SiteReviews\Commands;

use GeminiLabs\SiteReviews\Defaults\GoogleFeedProductDefaults;
use GeminiLabs\SiteReviews\Defaults\GoogleFeedReviewDefaults;
use GeminiLabs\SiteReviews\Helpers\Arr;
use GeminiLabs\SiteReviews\Helpers\Text;
use GeminiLabs\SiteReviews\Modules\GoogleFeed;
use GeminiLabs\SiteReviews\Modules\GoogleFeed\Xml;
use GeminiLabs\SiteReviews\Modules\Queue;
use GeminiLabs\SiteReviews\Modules\Rating;
use GeminiLabs\SiteReviews\Review;

/**
 * Writes one page of reviews to the Google product reviews feed and queues the next.
 */
class WriteGoogleFeed extends AbstractCommand
{
    public const PER_PAGE = 250;

    protected GoogleFeed $feed;
    protected int $page;
    /** @var array<int, array> post ID => the product's values */
    protected array $products = [];
    protected int $run;

    public function __construct(int $page = 1, int $run = 0)
    {
        $this->feed = glsr(GoogleFeed::class);
        $this->page = max(1, $page);
        $this->run = $run;
    }

    public function handle(): void
    {
        if (!$this->feed->isEnabled()) {
            $this->feed->remove();
            return;
        }
        if (!$this->start()) {
            return;
        }
        $reviews = glsr_get_reviews([
            'assigned_posts_types' => $this->postTypes(),
            'order' => 'asc',
            'orderby' => 'id',
            'page' => $this->page,
            'per_page' => static::PER_PAGE,
            'rating' => 1, // minimum rating
        ]);
        $entries = array_filter(array_map([$this, 'entry'], $reviews->reviews));
        $xml = implode('', array_map([glsr(Xml::class), 'review'], $entries));
        if (!$this->write($xml, \FILE_APPEND)) {
            return;
        }
        $pending = $this->feed->state()['pending'] + count($entries);
        $this->feed->update(['pending' => $pending]);
        if ($this->page < $reviews->max_num_pages) {
            glsr(Queue::class)->once(time(), GoogleFeed::QUEUED_ACTION, [
                'page' => $this->page + 1,
                'run' => $this->run,
            ]);
        } else {
            $this->finish($pending);
        }
        $this->pass();
    }

    /**
     * The values of a review for the file or an empty array to leave it out.
     */
    protected function entry(Review $review): array
    {
        $products = array_filter(array_map([$this, 'product'], $review->assigned_posts));
        $anonymous = __('Anonymous', 'site-reviews'); // the name Review gives an empty author
        $name = trim($review->author()) ?: $anonymous;
        $entry = [
            'content' => $review->content,
            'is_anonymous' => $name === $anonymous,
            'products' => array_values($products),
            'rating' => $review->rating,
            'rating_max' => Rating::max(),
            'review_id' => (string) $review->ID,
            'reviewer_name' => $name,
            'timestamp' => (string) mysql2date('Y-m-d\TH:i:s\Z', $review->date_gmt, false),
            'title' => $review->title,
            'url' => (string) (reset($products)['url'] ?? ''),
        ];
        $entry = glsr()->filterArray('google-feed/review', $entry, $review);
        $products = array_filter(Arr::consolidate($entry['products'] ?? []), 'is_array');
        $products = array_map(fn ($product) => glsr(GoogleFeedProductDefaults::class)->restrict($product), $products);
        $entry = glsr(GoogleFeedReviewDefaults::class)->restrict($entry);
        $entry['products'] = array_values(array_filter($products, fn ($product) => '' !== $product['url']));
        foreach (['content', 'title'] as $key) {
            $entry[$key] = Text::decode($entry[$key]); // Xml encodes it
        }
        return $this->isComplete($entry) ? $entry : [];
    }

    /**
     * Close the file and put it where Google fetches it.
     */
    protected function finish(int $count): void
    {
        if (!$this->write(glsr(Xml::class)->footer(), \FILE_APPEND)) {
            return;
        }
        if (!@rename($this->feed->tempPath(), $this->feed->path())) {
            $this->feed->update(['has_error' => true]);
            return;
        }
        $this->feed->update([
            'count' => $count,
            'has_error' => false,
            'pending' => 0,
            'written' => time(),
        ]);
    }

    /**
     * Check if the entry has every value the feed requires.
     */
    protected function isComplete(array $entry): bool
    {
        $required = ['content', 'review_id', 'reviewer_name', 'timestamp', 'url'];
        foreach ($required as $key) {
            if ('' === $entry[$key]) {
                return false;
            }
        }
        return !empty($entry['products'])
            && $entry['rating'] >= 1
            && $entry['rating'] <= $entry['rating_max'];
    }

    /**
     * @return string[] the feed's post types that are registered
     */
    protected function postTypes(): array
    {
        return array_values(array_filter($this->feed->postTypes(), 'post_type_exists'));
    }

    /**
     * The values of an assigned post for the file or an empty array if it isn't a product.
     */
    protected function product(int $postId): array
    {
        if (!isset($this->products[$postId])) {
            $product = [];
            if (in_array(get_post_type($postId), $this->postTypes()) && 'publish' === get_post_status($postId)) {
                $product = glsr()->filterArray('google-feed/product', [
                    'name' => (string) get_post_field('post_title', $postId), // the title without texturize
                    'url' => (string) get_permalink($postId),
                ], $postId);
            }
            $this->products[$postId] = $product;
        }
        return $this->products[$postId];
    }

    protected function publisher(): string
    {
        $name = Text::decode(get_bloginfo('name'));
        return '' !== trim($name) ? $name : (string) wp_parse_url(home_url(), \PHP_URL_HOST);
    }

    /**
     * Begin a run on the first page or check that this page belongs to the current run.
     */
    protected function start(): bool
    {
        if ($this->page > 1) {
            return $this->run === $this->feed->state()['run'];
        }
        $this->run = time();
        $this->feed->update([
            'pending' => 0,
            'run' => $this->run,
        ]);
        return $this->write(glsr(Xml::class)->header($this->publisher()));
    }

    protected function write(string $xml, int $flags = 0): bool
    {
        wp_mkdir_p(dirname($this->feed->tempPath()));
        if (false !== @file_put_contents($this->feed->tempPath(), $xml, $flags)) {
            return true;
        }
        $this->feed->update(['has_error' => true]);
        glsr_log()->error('The Google product reviews feed could not be written.');
        return false;
    }
}
