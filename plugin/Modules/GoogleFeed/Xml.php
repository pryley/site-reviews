<?php

namespace GeminiLabs\SiteReviews\Modules\GoogleFeed;

/**
 * Builds the XML of version 2.4 of Google's product reviews feed.
 *
 * @see https://developers.google.com/product-review-feeds/schema
 * @see http://www.google.com/shopping/reviews/schema/product/2.4/product_reviews.xsd
 */
class Xml
{
    public const SCHEMA = 'http://www.google.com/shopping/reviews/schema/product/2.4/product_reviews.xsd';
    public const VERSION = '2.4';

    public function footer(): string
    {
        return "</reviews>\n</feed>\n";
    }

    public function header(string $publisher): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<feed xmlns:vc="http://www.w3.org/2007/XMLSchema-versioning" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:noNamespaceSchemaLocation="'.static::SCHEMA.'">'."\n"
            .$this->element('version', static::VERSION)
            .'<publisher>'.$this->element('name', $publisher, false)."</publisher>\n"
            ."<reviews>\n";
    }

    /**
     * @param array $review the values of GoogleFeedReviewDefaults
     */
    public function review(array $review): string
    {
        $anonymous = $review['is_anonymous'] ? ' is_anonymous="true"' : '';
        $xml = [ // order is intentional: the XSD fixes it
            $this->element('review_id', $review['review_id']),
            sprintf("<reviewer><name%s>%s</name></reviewer>\n", $anonymous, $this->escape($review['reviewer_name'])),
            $this->element('review_timestamp', $review['timestamp']),
            $this->element('title', $review['title']),
            $this->element('content', $review['content']),
            sprintf('<review_url type="group">%s</review_url>'."\n", $this->escape($review['url'])),
            $this->images($review['reviewer_images']),
            sprintf('<ratings><overall min="1" max="%d">%d</overall></ratings>'."\n", $review['rating_max'], $review['rating']),
            '<products>'."\n".implode('', array_map([$this, 'product'], $review['products'])).'</products>'."\n",
            $this->boolean('is_verified_purchase', $review['is_verified_purchase']),
        ];
        return "<review>\n".implode('', $xml)."</review>\n";
    }

    /**
     * @param ?bool $value null leaves the element out
     */
    protected function boolean(string $name, ?bool $value): string
    {
        if (null === $value) {
            return '';
        }
        return $this->element($name, $value ? 'true' : 'false');
    }

    protected function element(string $name, string $value, bool $newline = true): string
    {
        if ('' === $value) {
            return '';
        }
        return sprintf('<%1$s>%2$s</%1$s>%3$s', $name, $this->escape($value), $newline ? "\n" : '');
    }

    protected function escape(string $value): string
    {
        // remove the characters XML 1.0 doesn't allow
        $value = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value);
        return htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param string[] $urls
     */
    protected function images(array $urls): string
    {
        if (empty($urls)) {
            return '';
        }
        $images = array_map(fn ($url) => '<reviewer_image>'.$this->element('url', $url, false).'</reviewer_image>', $urls);
        return '<reviewer_images>'.implode('', $images)."</reviewer_images>\n";
    }

    /**
     * @param string[] $values
     */
    protected function items(string $parent, string $child, array $values): string
    {
        if (empty($values)) {
            return '';
        }
        $items = array_map(fn ($value) => $this->element($child, $value, false), $values);
        return "<{$parent}>".implode('', $items)."</{$parent}>";
    }

    /**
     * @param array $product the values of GoogleFeedProductDefaults
     */
    protected function product(array $product): string
    {
        $ids = [ // order is intentional: the XSD fixes it
            $this->items('gtins', 'gtin', $product['gtins']),
            $this->items('skus', 'sku', $product['skus']),
            $this->items('brands', 'brand', $product['brands']),
        ];
        $ids = implode('', $ids);
        if ('' !== $ids) {
            $ids = "<product_ids>{$ids}</product_ids>\n";
        }
        return "<product>\n"
            .$ids
            .$this->element('product_name', $product['name'])
            .$this->element('product_url', $product['url'])
            ."</product>\n";
    }
}
