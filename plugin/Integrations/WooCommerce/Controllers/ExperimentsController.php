<?php

namespace GeminiLabs\SiteReviews\Integrations\WooCommerce\Controllers;

use GeminiLabs\SiteReviews\Concerns\HookProxy;
use GeminiLabs\SiteReviews\Contracts\ControllerContract;
use GeminiLabs\SiteReviews\Integrations\WooCommerce\ProductCommentQuery;
use GeminiLabs\SiteReviews\Review;

class ExperimentsController implements ControllerContract
{
    use HookProxy;

    public array $savedQueries = [];

    /**
     * @param mixed  $value
     * @param int    $objectId
     * @param string $metaKey
     * @param bool   $single
     *
     * @return mixed
     *
     * @filter get_comment_metadata
     */
    public function filterProductCommentMeta($value, $objectId, $metaKey, $single)
    {
        if (Review::isReview($objectId)) {
            $review = glsr_get_review($objectId);
            $value = $review[$metaKey];
            return $single ? $value : [$value];
        }
        return $value;
    }

    /**
     * Return reviews for a product comment query if every query var can be translated.
     *
     * @param mixed             $data
     * @param \WP_Comment_Query $query
     *
     * @return mixed
     *
     * @filter comments_pre_query
     */
    public function filterProductCommentsQuery($data, $query)
    {
        $translator = glsr(ProductCommentQuery::class);
        $vars = glsr()->args($query->query_vars);
        if (!$translator->isProductQuery($vars)) {
            return $data;
        }
        if (!$translator->canTranslateQuery($vars)) {
            glsr_log()->debug('A product comment query was not filtered because its query vars do not match.')
                ->debug($query->query_vars);
            return $data;
        }
        $hash = $translator->hash($vars);
        if (!array_key_exists($hash, $this->savedQueries)) {
            $this->savedQueries[$hash] = $translator->results($vars);
        }
        return $this->savedQueries[$hash];
    }
}
