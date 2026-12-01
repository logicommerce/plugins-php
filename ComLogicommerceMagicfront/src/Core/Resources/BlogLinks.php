<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The links the blog pieces paint, built here so a piece only chooses how they look (E31, #5937; contract
 * `blog-5703/contrato.md` §2.1 and §2.4): the listing's pages (`page.blogPagination`) and the archive's months
 * (`page.blogArchive`). Pure: no FWK, no SDK, so the store and the editor sample build the same links.
 *
 * The query keeps only the names Varnish lets through (`FWK\Enums\Parameters`: `page`, `q`, `fromDate`, `toDate`):
 * any other parameter on a blog page would be removed before PHP sees it (contract rule 6).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogLinks {

    public const PAGE = 'page';

    public const QUERY = 'q';

    public const FROM_DATE = 'fromDate';

    public const TO_DATE = 'toDate';

    /** What a listing keeps from page to page: the search and the archive month. */
    public const KEPT = [self::QUERY, self::FROM_DATE, self::TO_DATE];

    /** The archive lists this many months at most. */
    public const ARCHIVE_MONTHS = 24;

    /** The plugin's own route (`ComLogicommerceMagicfrontController`), never cached: the blog's actions and reads. */
    public const PLUGIN_ROUTE = '/lc_ecom_internal/resources/plugin_route/com.logicommerce.magicfront';

    /** Its `type` of each blog action (contract §2.6) and of the editor's list to pick a real one (§4.2). */
    public const TYPE_COMMENTS = 'mffBlogComments';

    public const TYPE_COMMENT = 'mffBlogComment';

    public const TYPE_RATE = 'mffBlogRate';

    public const TYPE_LIKE = 'mffBlogLike';

    public const TYPE_DISLIKE = 'mffBlogDislike';

    public const TYPE_HIT = 'mffBlogHit';

    /** The comments piece's page size, capped like every page the plugin asks for. */
    public const COMMENTS_PER_PAGE_MAX = 50;

    /** The comments piece's page size (its `perPage` setting, 1 to 50); null without one (the API's own). */
    public static function commentsPerPage(array $settings): ?int {
        $perPage = (int) ($settings['perPage'] ?? 0);
        return $perPage > 0 ? min($perPage, self::COMMENTS_PER_PAGE_MAX) : null;
    }

    /**
     * `$path` with `$params` in its query, in the order given and without the empty ones. Page 1 goes without
     * the parameter: it is the listing's own address, and one address per page keeps one entry in Varnish.
     *
     * @param array<string, scalar|null> $params
     */
    public static function url(string $path, array $params): string {
        $query = [];
        foreach ($params as $name => $value) {
            if ($value === null || $value === '' || ($name === self::PAGE && (int) $value <= 1)) {
                continue;
            }
            $query[$name] = (string) $value;
        }
        return $query === [] ? $path : $path . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** The plugin route for `$type`, with `$params` (`id` of the post…) in its query. */
    public static function action(string $type, array $params = []): string {
        return self::url(self::PLUGIN_ROUTE, ['type' => $type] + $params);
    }

    /**
     * `page.blogPostActions` of a post: the routes the reactions piece posts to, and the one «Ver más comentarios»
     * reads. Without a post (id 0, the editor's sample) every route is '': nothing is voted on a sample post.
     */
    public static function postActions(int $postId): array {
        $route = static fn(string $type): string => $postId > 0 ? self::action($type, ['id' => $postId]) : '';
        return [
            'rateUrl'     => $route(self::TYPE_RATE),
            'likeUrl'     => $route(self::TYPE_LIKE),
            'dislikeUrl'  => $route(self::TYPE_DISLIKE),
            'hitUrl'      => self::hitUrl($postId),
            'commentsUrl' => $route(self::TYPE_COMMENTS),
        ];
    }

    /**
     * The route that counts a visit to a post ('' without one). The plugin calls it once per load of a published article
     * page ({@see self::visitScript()}), whatever pieces the page has; postReactions@1's own call is the same one.
     */
    public static function hitUrl(int $postId): string {
        return $postId > 0 ? self::action(self::TYPE_HIT, ['id' => $postId]) : '';
    }

    /**
     * `{url, postId}` of the visit script the article page carries, or null when it must not count: without a post (the
     * editor's sample) and in the editor (the canvas and the preview tab, `$preview`). The page is cached for everybody
     * (contract rule 7), so the HTML only says where to count and the browser of each visitor does it.
     */
    public static function visitScript(int $postId, bool $preview): ?array {
        return $postId > 0 && !$preview ? ['url' => self::hitUrl($postId), 'postId' => $postId] : null;
    }

    /**
     * `page.blogCommentForm` of a post: where the form posts (the plugin's own handler, one for a new comment and for
     * an answer), whether it asks for a captcha (when the store has a captcha plugin, {@see CaptchaPlugin}), who may
     * comment (the blog settings' `commentsMode`) and whether that needs a session. Whether the visitor has one is not
     * here: the page is cached for everybody (contract rule 7), so the piece's script asks, or the route answers «login
     * required».
     */
    public static function commentForm(int $postId, string $commentsMode, bool $captcha): array {
        return [
            'action'        => $postId > 0 ? self::action(self::TYPE_COMMENT, ['id' => $postId]) : '',
            'postId'        => $postId,
            'captcha'       => $captcha,
            'commentsMode'  => $commentsMode,
            'requiresLogin' => $commentsMode === 'ONLY_REGISTERED_USERS',
        ];
    }

    /**
     * `page.blogPagination`: `{page, totalPages, previous, next, pages: [{number, url, current}]}`, every link
     * keeping `$kept` (the search and the archive month). A listing without posts has no pages, and no links.
     *
     * @param array<string, scalar|null> $kept
     */
    public static function pagination(int $page, int $totalPages, string $path, array $kept): array {
        $totalPages = max(0, $totalPages);
        $page       = $totalPages === 0 ? 1 : min(max(1, $page), $totalPages);
        $link       = static fn(int $number): string => self::url($path, $kept + [self::PAGE => $number]);
        $pages      = [];
        for ($number = 1; $number <= $totalPages; $number++) {
            $pages[] = ['number' => $number, 'url' => $link($number), 'current' => $number === $page];
        }
        return [
            'page'       => $page,
            'totalPages' => $totalPages,
            'previous'   => $page > 1 ? $link($page - 1) : null,
            'next'       => $page < $totalPages ? $link($page + 1) : null,
            'pages'      => $pages,
        ];
    }

    /**
     * `page.blogArchive`: `[{year, month, url}]`, the months of `$posts` (newest first, as the API sorts them by
     * publication date), up to {@see ARCHIVE_MONTHS}. Each month links to the blog home listing that month.
     * `$complete` says whether `$posts` are ALL the blog's posts: when they are not (one page of 100, the API's
     * maximum, and there are more) and they fill fewer months than the archive shows, the list goes on backwards
     * with the months before, unchecked — a blog with more than 100 posts hardly ever has an empty month, and there
     * is no aggregate call in the API to know.
     *
     * @param iterable $posts BlogPost DTOs or arrays with `publicationDate`
     */
    public static function archive(iterable $posts, string $homeUrl, bool $complete): array {
        $months = [];
        foreach ($posts as $post) {
            $month = self::monthOf($post);
            if ($month !== null && !in_array($month, $months, true)) {
                $months[] = $month;
            }
        }
        rsort($months);
        $months = array_slice($months, 0, self::ARCHIVE_MONTHS);
        if (!$complete && $months !== []) {
            $last = \DateTimeImmutable::createFromFormat('!Y-m', end($months));
            while (count($months) < self::ARCHIVE_MONTHS) {
                $last     = $last->modify('-1 month');
                $months[] = $last->format('Y-m');
            }
        }
        $out = [];
        foreach ($months as $month) {
            [$year, $number] = array_map('intval', explode('-', $month));
            $out[] = ['year' => $year, 'month' => $number, 'url' => self::url($homeUrl, self::monthRange($year, $number))];
        }
        return $out;
    }

    /** `{fromDate, toDate}` of a whole month, the dates the blog listing filters by. */
    public static function monthRange(int $year, int $month): array {
        $first = \DateTimeImmutable::createFromFormat('!Y-n-j', $year . '-' . $month . '-1');
        return [self::FROM_DATE => $first->format('Y-m-d'), self::TO_DATE => $first->format('Y-m-t')];
    }

    /**
     * `page.blogDateRange`: `{fromDate, toDate}` when the request asks for a valid range (both `AAAA-MM-DD`, from not
     * after to), null otherwise. A half or broken range filters nothing, so the page says it lists nothing by date.
     */
    public static function dateRange(mixed $fromDate, mixed $toDate): ?array {
        $from = self::date($fromDate);
        $to   = self::date($toDate);
        if ($from === null || $to === null || $from > $to) {
            return null;
        }
        return [self::FROM_DATE => $from->format('Y-m-d'), self::TO_DATE => $to->format('Y-m-d')];
    }

    /** The search the request carries, trimmed; '' without one. */
    public static function query(mixed $q): string {
        return is_string($q) ? trim($q) : '';
    }

    private static function date(mixed $value): ?\DateTimeImmutable {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }

    /** `AAAA-MM` of a post's publication date, from the SDK DTO (a `Date`) or from an array (a string). */
    private static function monthOf(mixed $post): ?string {
        $date = is_array($post) ? ($post['publicationDate'] ?? null)
            : (is_object($post) && method_exists($post, 'getPublicationDate') ? $post->getPublicationDate() : null);
        if (is_object($date) && method_exists($date, 'getDateTime')) {
            $date = $date->getDateTime();
        }
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m');
        }
        return is_string($date) && preg_match('/^(\d{4}-\d{2})/', $date, $m) === 1 ? $m[1] : null;
    }
}
