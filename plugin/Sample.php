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
            'post_title' => _x('Fjord raincoat WD', 'admin-text', 'site-reviews'),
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
            'content' => _x('My dog works outside in all weather so his gear has to hold up. We\'ve had this coat for about a month now and even after hours in the rain his back is always dry. It doesn\'t shift or catch on anything when he\'s going over rocks or through water and he moves like he isn\'t wearing it. The mud wipes straight off too which is a bonus. It does come up a little big so if your dog is between sizes like mine I\'d get the smaller one. Still the best coat he\'s worked in!', 'admin-text', 'site-reviews'),
            'custom' => [],
            'date' => current_time('mysql'),
            'date_gmt' => current_time('mysql', true),
            'email' => 'emma@example.com',
            'ID' => 0,
            'ip_address' => '192.0.2.1', // reserved for documentation
            'is_approved' => true,
            'is_verified' => true,
            'rating' => 4,
            'response' => _x('Hi Emma, thank you for giving it a proper test! It\'s great to hear the coat is holding up on the job. You\'re right about the sizing, we usually suggest the smaller one when a dog is between sizes. Stay safe out there both of you!', 'admin-text', 'site-reviews'),
            'status' => 'publish',
            'title' => _x('Great coat, check the sizing', 'admin-text', 'site-reviews'),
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
