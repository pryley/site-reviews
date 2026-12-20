<?php

namespace GeminiLabs\SiteReviews;

/**
 * The sample review of a test email with its post, category and user, all held in memory.
 * The product's name and description are Non-stop dogwear's (nonstopdogwear.com/products/fjord-raincoat-wd).
 */
class Sample
{
    public function post(): \WP_Post
    {
        return new \WP_Post((object) [
            'ID' => 0,
            'post_excerpt' => _x('A robust, wind and waterproof raincoat for dogs on a mission. It withstands pouring rain, stays secure in strong winds, and offers excellent breathability.', 'admin-text', 'site-reviews'),
            'post_status' => 'publish',
            'post_title' => _x('Fjord raincoat', 'admin-text', 'site-reviews'),
            'post_type' => 'post',
        ]);
    }

    public function review(): Review
    {
        // build the review from these values only
        return new Review([
            'assigned_posts' => [],
            'assigned_terms' => [],
            'assigned_users' => [],
            'author' => _x('Emma Carter', 'admin-text', 'site-reviews'),
            'author_id' => 0,
            'avatar' => '',
            'content' => _x('We bought the Fjord raincoat for our five year old German Shorthaired Pointer, who refuses to slow down in any weather. It kept him dry through an hour of pouring rain and did not shift once, even when he was running flat out through the forest. The fit is snug without getting in the way of his movement, and the fabric breathes well enough that he was not damp underneath afterwards. It is easy to put on, quick to rinse clean, and it still looks new after a muddy month. We are very happy with it and would buy it again.', 'admin-text', 'site-reviews'),
            'custom' => [],
            'date' => current_time('mysql'),
            'date_gmt' => current_time('mysql', true),
            'email' => 'emma@example.com',
            'ID' => 0,
            'ip_address' => '192.0.2.1', // reserved for documentation
            'is_approved' => true,
            'is_verified' => true,
            'rating' => 4,
            'response' => _x('Hi Emma, thank you for the wonderful review and for taking the time to share your experience. We are so pleased the Fjord raincoat is keeping your dog dry on his adventures, and we hope it serves you both well for many walks to come!', 'admin-text', 'site-reviews'),
            'status' => 'publish',
            'title' => _x('Dry through a full hour of rain', 'admin-text', 'site-reviews'),
            'type' => 'local',
        ], false);
    }

    public function term(): \WP_Term
    {
        return new \WP_Term((object) [
            'name' => _x('Dog Coats', 'admin-text', 'site-reviews'),
            'slug' => 'dog-coats',
            'taxonomy' => glsr()->taxonomy,
            'term_id' => 0,
            'term_taxonomy_id' => 0,
        ]);
    }

    public function user(): \WP_User
    {
        return new \WP_User((object) [
            'display_name' => _x('Daniel Reed', 'admin-text', 'site-reviews'),
            'ID' => 0,
            'user_email' => 'daniel@example.com',
            'user_login' => 'daniel',
            'user_nicename' => 'daniel-reed',
        ]);
    }
}
