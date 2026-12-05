<?php

namespace GeminiLabs\SiteReviews;

/**
 * The maximum size limits of the form fields, REST route arguments, sanitizers and validators.
 */
class Limits
{
    // form fields
    public const FIELD = 250; // max chars of a field
    public const FIELD_EMAIL = 100; // the email column of the ratings table
    public const FIELD_TEXTAREA = 10000;
    public const FIELD_URL = 250; // the url/avatar column of the ratings table

    // REST route arguments
    public const ATTRIBUTES = 50; // max attributes of a shortcode
    public const DATE = self::SANITIZER_DATE;
    public const EMAIL = self::SANITIZER_EMAIL;
    public const IDS = 2000; // max chars of IDs joined by commas
    public const IP = self::SANITIZER_IP_ADDRESS;
    public const ITEMS = 100; // max number of items in an array
    public const ITEMS_MANY = 1000; // max number of IDs in a larger array (i.e. include, exclude)
    public const KEY = 100; // max chars of a license key or one-time token
    public const PROPERTIES = 100; // max properties of an object
    public const SEARCH = 200; // max chars in a search term
    public const SLUG = self::SANITIZER_SLUG;
    public const TEXT = self::SANITIZER_TEXT_HTML;
    public const TEXT_LINE = self::SANITIZER_TEXT;
    public const TOKEN = 10000; // max chars of a captcha response token
    public const URL = self::SANITIZER_URL;

    // sanitizers
    public const SANITIZER_ARRAY_ITEMS = 1000; // max number of items in an array
    public const SANITIZER_ARRAY_STRING = 10000; // max chars of all items
    public const SANITIZER_ARRAY_STRING_ITEMS = 100;
    public const SANITIZER_ATTR_STYLE = 2000;
    public const SANITIZER_COLOR = 50;
    public const SANITIZER_CONDITIONS = 5000; // max chars of all conditions
    public const SANITIZER_CONDITIONS_ITEMS = 50;
    public const SANITIZER_DATE = 64;
    public const SANITIZER_DATE_FORMAT = 50;
    public const SANITIZER_EMAIL = 100; // the user_email column
    public const SANITIZER_EMAILS = 1000;
    public const SANITIZER_ID = 32;
    public const SANITIZER_IP_ADDRESS = 45; // an IPv6 address with an IPv4 tail
    public const SANITIZER_JSON = 20000;
    public const SANITIZER_KEY = 32;
    public const SANITIZER_NAME = 100;
    public const SANITIZER_SLUG = 200; // the post_name column
    public const SANITIZER_STRING = 1000; // a string sanitizer with no limit of its own
    public const SANITIZER_TEXT = 1000;
    public const SANITIZER_TEXT_HTML = 20000; // text-html and text-plain keys
    public const SANITIZER_TEXT_MULTILINE = 10000;
    public const SANITIZER_TEXT_POST = 100000;
    public const SANITIZER_TEXT_TEMPLATE = 20000;
    public const SANITIZER_TIMESTAMP = 20;
    public const SANITIZER_URL = 2048;
    public const SANITIZER_USER_EMAIL = 100; // the user_email column
    public const SANITIZER_USER_NAME = 250; // the display_name column
    public const SANITIZER_VERSION = 32;

    // validators
    public const VALIDATOR_BLACKLIST = 256; // max chars of a blacklist entry
}
