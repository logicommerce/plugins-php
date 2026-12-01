<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * MagicFront page types (`pageType` of the page record and the published blob) that paint a sample in the editor,
 * and the `GET /samples/{kind}` kind of each.
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class MagicfrontPageType extends Enum {

    public const PRODUCT = 'PRODUCT';

    public const CATEGORY = 'CATEGORY';

    public const BASKET = 'BASKET';

    public const CHECKOUT = 'CHECKOUT';

    public const USER_AREA = 'USER_AREA';

    public const BLOG_HOME = 'BLOG_HOME';

    public const BLOG_CATEGORY = 'BLOG_CATEGORY';

    public const BLOG_TAGS = 'BLOG_TAGS';

    public const BLOG_AUTHOR = 'BLOG_AUTHOR';

    public const BLOG_POST = 'BLOG_POST';

    /** The blog page types, and the store route each one paints with its real post, category, tag or author. */
    public const BLOG_ROUTE = [
        self::BLOG_HOME     => 'BLOG_HOME',
        self::BLOG_CATEGORY => 'BLOG_CATEGORY',
        self::BLOG_TAGS     => 'BLOG_TAG',
        self::BLOG_AUTHOR   => 'BLOG_BLOGGER',
        self::BLOG_POST     => 'BLOG_POST',
    ];

    public const SAMPLE_KIND = [
        self::PRODUCT       => 'product',
        self::CATEGORY      => 'category',
        self::BASKET        => 'checkout',
        self::CHECKOUT      => 'checkout',
        self::USER_AREA     => 'account',
        self::BLOG_HOME     => 'blog',
        self::BLOG_CATEGORY => 'blog',
        self::BLOG_TAGS     => 'blog',
        self::BLOG_AUTHOR   => 'blog',
        self::BLOG_POST     => 'blog',
    ];
}
