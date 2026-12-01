<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * The editor's simulator: the canvas URL (and the per-widget refresh) carries the situation the SAMPLE product,
 * category, account customer and blog must be painted in, and the plugin forwards it to `GET /samples/{kind}` as
 * `stock` / `offer` / `reviews` / `listing` / `viewer` / `account` / `link` / `licenses` / `order` / `blog*`. The backend owns the meaning and the defaults (an unknown or missing
 * value is the sample as it ships); this side only copies what it got. A real product is never affected.
 * `wishlist` is not sample data but the simulated SHOPPER: it stays here, read by `mff_product_wishlist()`.
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class SampleSituationParam extends Enum {

    /** `in` | `low` | `reserve` | `out` */
    public const STOCK = 'mff_sample_stock';

    /** `on` | `off` */
    public const OFFER = 'mff_sample_offer';

    /** `some` | `none` — the sample product with or without reviews. */
    public const REVIEWS = 'mff_sample_reviews';

    /** `full` | `empty` — the sample category's listing with or without products. */
    public const LISTING = 'mff_sample_listing';

    /** `in` — the simulated shopper is logged in and has the sample product in their favourites. Canvas only. */
    public const WISHLIST = 'mff_sample_wishlist';

    /** `anonymous` | `logged` — the sample checkout's shopper is a guest or a signed-in account. */
    public const AUTH = 'mfSampleAuth';

    /** `full` | `empty` — the sample checkout's basket with or without rows. */
    public const BASKET = 'mfSampleBasket';

    /**
     * The account page's «Who is looking?» (E22, #4502): `customer` | `company` | `agent` | `guest`. `mf` + camelCase,
     * like every new MagicFront param; the product ones above keep their published snake_case names.
     */
    public const VIEWER = 'mfSampleViewer';

    /** `full` | `empty` — the sample customer's account with or without orders, addresses, points and vouchers. */
    public const ACCOUNT = 'mfSampleAccount';

    /** `valid` | `expired` — the e-mail link of the new-password and verify pages. */
    public const LINK = 'mfSampleLink';

    /** `all` | `none` — the sample company's licences for roles and for the order approval workflow. */
    public const LICENSES = 'mfSampleLicenses';

    /** `found` | `pickup` | `no-shipments` | `none` | `not-found` — the open order of the order details. */
    public const ORDER = 'mfSampleOrder';

    /** The blog sample (E31, #5937): `with` | `without` — posts, categories and authors with or without pictures. */
    public const BLOG_IMAGES = 'mfSampleBlogImages';

    /** `many` | `one` | `none` — how many posts the blog lists (the open post is always there). */
    public const BLOG_POSTS = 'mfSampleBlogPosts';

    /** `some` | `none` — the open post with or without comments. */
    public const BLOG_COMMENTS = 'mfSampleBlogComments';

    /** `none` | `results` | `empty` — the blog home without a search, searching with results or with none. */
    public const BLOG_SEARCH = 'mfSampleBlogSearch';

    /** `all` | `registered` | `none` — who may comment (the blog settings' `commentsMode`). */
    public const BLOG_COMMENTS_MODE = 'mfSampleBlogCommentsMode';

    /** Request param → backend query param of `GET /samples/{kind}`. */
    public const BACKEND = [
        self::STOCK   => 'stock',
        self::OFFER   => 'offer',
        self::REVIEWS => 'reviews',
        self::LISTING => 'listing',
        self::VIEWER  => 'viewer',
        self::ACCOUNT => 'account',
        self::LINK    => 'link',
        self::LICENSES => 'licenses',
        self::ORDER   => 'order',
        self::AUTH    => 'auth',
        self::BASKET  => 'basket',
        self::BLOG_IMAGES        => 'blogImages',
        self::BLOG_POSTS         => 'blogPosts',
        self::BLOG_COMMENTS      => 'blogComments',
        self::BLOG_SEARCH        => 'blogSearch',
        self::BLOG_COMMENTS_MODE => 'blogCommentsMode',
    ];

    /**
     * The backend query params for what the request carries, read through `$read(paramName)`; only the
     * non-empty ones, so a canvas without the simulator asks for exactly the URL it always asked for.
     *
     * @param callable $read
     * @return array
     */
    public static function fromRequest(callable $read): array {
        $out = [];
        foreach (self::BACKEND as $param => $query) {
            $value = $read($param);
            if (is_string($value) && trim($value) !== '') {
                $out[$query] = trim($value);
            }
        }
        return $out;
    }
}
