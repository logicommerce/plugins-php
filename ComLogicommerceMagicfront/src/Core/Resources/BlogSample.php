<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Core\Services\BlogPageBinder;
use Plugins\ComLogicommerceMagicfront\Enums\MagicfrontPageType;
use SDK\Core\Dtos\ElementCollection;
use SDK\Dtos\Blog\BlogCategory;
use SDK\Dtos\Blog\Blogger;
use SDK\Dtos\Blog\BlogPost;
use SDK\Dtos\Blog\BlogPostComment;
use SDK\Dtos\Blog\BlogTag;
use SDK\Dtos\Catalog\Product\Product;
use SDK\Dtos\Settings\BlogSettings;

/**
 * Paints MagicFront's sample blog (`GET /samples/blog`, E31, #5937; contract §4) on a blog page that has no real post,
 * category, tag or author — the editor canvas and the preview, which load the page from the shop root —, in the
 * situation the editor's simulator chose (`mfSampleBlog*`). It sets the same `page.*` keys, with the same SDK DTOs, a
 * real blog route sets, and only the ones that route sets: a category page gets `page.blogCategory` and no
 * `page.post`, as in the store, so a piece that tells the routes apart by what it has reads the sample right.
 *
 * What depends on the store's routes is built here as the store builds it: the listing's pages, the archive's links,
 * the blog home's address. The actions of the sample post have no route: nothing is voted on a sample post.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogSample {

    /** The listing page types: they get the route's list and its pages. */
    private const LISTINGS = [
        MagicfrontPageType::BLOG_HOME, MagicfrontPageType::BLOG_CATEGORY, MagicfrontPageType::BLOG_TAGS, MagicfrontPageType::BLOG_AUTHOR,
    ];

    /** Sets the sample on every page of `$pages` and, on each «Artículos», its own posts. */
    public static function attach(?ElementCollection $pages, array $sample, string $pageType, string $homeUrl): void {
        if ($pages === null || $sample === [] || !isset(MagicfrontPageType::BLOG_ROUTE[$pageType])) {
            return;
        }
        // The route's list in pages of the size the store asks the API for (BlogControllerTrait): «Kiosco», a listing
        // of 7, painted 6 in the canvas with the sample's own page size.
        $data = self::pageData($sample, $pageType, $homeUrl, BlogArticles::routePerPage($pages->getItems()));
        (new BlogPageBinder($data))->applyTo($pages);
        self::fillArticles(BlogArticles::instances($pages->getItems()), $data, $homeUrl);
    }

    /**
     * Only the posts of `$instances` — «Artículos» the canvas paints off a blog page (the latest posts on a home page),
     * where the API is not asked (contract rule 3). As in the store off a blog route, `page` lists nothing.
     *
     * @param array $instances blogListing pages
     */
    public static function attachArticles(array $instances, array $sample, string $homeUrl): void {
        if ($instances === [] || $sample === []) {
            return;
        }
        $data = self::pageData($sample, MagicfrontPageType::BLOG_HOME, $homeUrl);
        unset($data['blogPosts']);
        self::fillArticles($instances, $data, $homeUrl);
    }

    /** Each instance's own posts out of the sample's lists, picked with the rule the store's API follows. */
    private static function fillArticles(array $instances, array $data, string $homeUrl): void {
        $post   = $data['post'] ?? null;
        $postId = $post instanceof BlogPost ? (int) $post->getId() : 0;
        foreach ($instances as $instance) {
            $spec   = BlogArticles::spec($instance->getModuleSettings() ?? []);
            $entity = self::sourceEntity($spec, $data);
            $pick   = $spec;
            if ($entity === null && $spec['id'] === 0 && isset(BlogArticles::ID_SETTING[$spec['source']])) {
                // Nothing picked yet (a template's «a section you choose»): the sample's first category, tag or author
                // stands in, with its name and its posts, as everything else in the canvas shows the sample. The store
                // still lists nothing until the merchant picks one.
                $entity = self::firstEntity($spec, $data);
                $pick['id'] = $entity === null ? 0 : (int) BlogArticles::idOf($entity);
            }
            if ($entity === null && $pick['id'] > 0) {
                // A real category, tag or author the sample does not have: the sample's posts stand in for its own.
                $pick['source'] = BlogArticles::LATEST;
            }
            $source = match ($spec['source']) {
                BlogArticles::PAGE    => $data['blogPosts'] ?? null,
                BlogArticles::RELATED => $data['blogRelatedPosts'] ?? [],
                default               => $data['blogRecentPosts'] ?? null,
            };
            $items  = $source instanceof ElementCollection ? $source->getItems() : (is_array($source) ? $source : []);
            $picked = BlogArticles::select($pick, $items, $postId);
            // The route's own list, with its pagination, unless the instance cuts it (BlogArticlesProvider::articles).
            $instance->setBlogArticles($spec['source'] === BlogArticles::PAGE && $source instanceof ElementCollection
                && count($picked) === count($items)
                ? $source
                : new ElementCollection(['items' => $picked]));
            $instance->setBlogArticlesSource(BlogArticles::sourceInfo($entity, $homeUrl));
        }
    }

    /**
     * The `page.*` keys of the sample for `$pageType`, hydrated into the SDK DTOs the store's blog routes yield. A
     * listing route's `blogPosts` is the first page of its list in pages of `$perPage` (the page's
     * {@see BlogArticles::routePerPage()}), or of the sample's own size when the page sets none, as the API's.
     *
     * @return array<string, mixed>
     */
    public static function pageData(array $sample, string $pageType, string $homeUrl, ?int $perPage = null): array {
        $data = [
            'blogRecentPosts' => self::collection($sample, 'blogRecentPosts', BlogPost::class),
            'blogCategories'  => self::collection($sample, 'blogCategories', BlogCategory::class),
            'blogTags'        => self::collection($sample, 'blogTags', BlogTag::class),
            'blogBloggers'    => self::collection($sample, 'blogBloggers', Blogger::class),
            'blogSettings'    => is_array($sample['blogSettings'] ?? null) ? new BlogSettings($sample['blogSettings']) : null,
            // The sample looks as a visitor without session (with `registered`, the invitation to log in shows).
            'userLogged'      => false,
            'blogHomeUrl'     => $homeUrl,
            'blogArchive'     => self::archive($sample, $homeUrl),
            'blogQuery'       => $pageType === MagicfrontPageType::BLOG_HOME ? (string) ($sample['blogQuery'] ?? '') : '',
            'blogDateRange'   => null,
            'breadcrumb'      => self::trail($sample, $pageType),
        ];
        $entity = match ($pageType) {
            MagicfrontPageType::BLOG_CATEGORY => self::item($sample, 'blogCategory', BlogCategory::class),
            MagicfrontPageType::BLOG_TAGS     => self::item($sample, 'blogTag', BlogTag::class),
            MagicfrontPageType::BLOG_AUTHOR   => self::item($sample, 'blogger', Blogger::class),
            default                           => null,
        };
        match ($pageType) {
            MagicfrontPageType::BLOG_CATEGORY => $data += ['blogCategory' => $entity, 'category' => $entity],
            MagicfrontPageType::BLOG_TAGS     => $data += ['blogTag' => $entity],
            MagicfrontPageType::BLOG_AUTHOR   => $data += ['blogger' => $entity],
            default                           => null,
        };
        if (in_array($pageType, self::LISTINGS, true)) {
            $posts = self::collection(self::routePosts($sample, $pageType, $perPage), 'blogPosts', BlogPost::class);
            $path  = BlogArticles::entityUrl($entity);
            $data['blogPosts']      = $posts;
            $data['blogPagination'] = BlogLinks::pagination(
                $posts?->getPagination()?->getPage() ?? 1,
                $posts?->getPagination()?->getTotalPages() ?? 0,
                $path !== '' ? $path : $homeUrl,
                $data['blogQuery'] !== '' ? [BlogLinks::QUERY => $data['blogQuery']] : []
            );
        }
        if ($pageType === MagicfrontPageType::BLOG_POST) {
            $settings = $data['blogSettings'];
            $data['post']                = self::item($sample, 'post', BlogPost::class);
            $data['blogComments']        = self::collection($sample, 'blogComments', BlogPostComment::class);
            $data['blogRelatedPosts']    = self::items($sample, 'blogRelatedPosts', BlogPost::class);
            $data['blogRelatedProducts'] = self::items($sample, 'blogRelatedProducts', Product::class);
            $data['blogPostActions']     = BlogLinks::postActions(0);
            $data['blogCommentForm']     = BlogLinks::commentForm(0, $settings instanceof BlogSettings ? $settings->getCommentsMode() : '', false);
        }
        return $data;
    }

    /**
     * `page.breadcrumb` of the route, as the store's mffBlogCrumbs builds it: the sample's start (home › blog), then the
     * category, tag or author the route names, or on a post its section and its title. Without it the breadcrumb of a
     * blog template painted the canvas's generic example (Home › Section › Current page).
     *
     * @return array<int, array{label: string, url: string}>
     */
    private static function trail(array $sample, string $pageType): array {
        $crumbs = array_values(array_filter(is_array($sample['breadcrumb'] ?? null) ? $sample['breadcrumb'] : [], 'is_array'));
        $leaf   = static fn(string $label): array => $label === '' ? [] : [['label' => $label, 'url' => '']];
        $named  = static fn(string $key): array => is_array($sample[$key] ?? null) ? $leaf(BlogArticles::entityName($sample[$key])) : [];
        $post   = is_array($sample['post'] ?? null) ? $sample['post'] : [];
        return array_merge($crumbs, match ($pageType) {
            MagicfrontPageType::BLOG_CATEGORY => $named('blogCategory'),
            MagicfrontPageType::BLOG_TAGS     => $named('blogTag'),
            MagicfrontPageType::BLOG_AUTHOR   => $named('blogger'),
            MagicfrontPageType::BLOG_POST     => array_merge($leaf((string) ($post['mainCategoryName'] ?? '')), $leaf(BlogArticles::entityName($post))),
            default                           => [],
        });
    }

    /** The source each listing route lists, as an «Artículos» spec would name it. */
    private const ROUTE_SOURCE = [
        MagicfrontPageType::BLOG_CATEGORY => [BlogArticles::CATEGORY, 'blogCategory'],
        MagicfrontPageType::BLOG_TAGS     => [BlogArticles::TAG, 'blogTag'],
        MagicfrontPageType::BLOG_AUTHOR   => [BlogArticles::BLOGGER, 'blogger'],
    ];

    /**
     * The sample with `blogPosts` being the first page of what the route lists, as the store's route asks it. A category,
     * tag or author page lists ITS posts, picked out of all the sample's posts with the rule of BlogArticles (a category
     * page «Guías» showed posts of «Ideas»); the blog home lists the sample's `blogPosts`, every post or the search's
     * results. The page size is `$perPage` (the page's routePerPage) or, without one, the sample's
     * (SampleBlogSituation.LISTING_PER_PAGE): the sample sends the WHOLE list, and only the page tree knows its size.
     */
    private static function routePosts(array $sample, string $pageType, ?int $perPage = null): array {
        [$source, $entityKey] = self::ROUTE_SOURCE[$pageType] ?? [null, null];
        $entity = $source !== null && is_array($sample[$entityKey] ?? null) ? $sample[$entityKey] : null;
        $listed = is_array($sample['blogPosts'] ?? null) ? $sample['blogPosts'] : [];
        $size   = max(1, $perPage ?? (int) ($listed['pagination']['perPage'] ?? 6));
        if ($source === null) {
            if (!is_array($listed['items'] ?? null)) {
                return $sample;
            }
            $mine  = array_values(array_filter(is_array($listed['items'] ?? null) ? $listed['items'] : [], 'is_array'));
            // A sample cut to its first page (one of before) still says how many there are.
            $total = max(count($mine), (int) ($listed['pagination']['totalItems'] ?? 0));
        } else {
            $all = $sample['blogRecentPosts']['items'] ?? null;
            if ($entity === null || !is_array($all)) {
                return $sample;
            }
            $spec  = ['source' => $source, 'id' => (int) ($entity['id'] ?? 0), 'order' => 'date', 'count' => null, 'excludeCurrent' => false];
            $mine  = BlogArticles::select($spec, array_values(array_filter($all, 'is_array')));
            $total = count($mine);
        }
        $sample['blogPosts'] = [
            'items'      => array_slice($mine, 0, $size),
            'pagination' => ['page' => 1, 'perPage' => $size, 'totalItems' => $total,
                'totalPages' => $total === 0 ? 0 : (int) ceil($total / $size)],
        ];
        return $sample;
    }

    /** The first category, tag or author of the sample's list for the spec's source, or null. */
    private static function firstEntity(array $spec, array $data): mixed {
        $list = match ($spec['source']) {
            BlogArticles::CATEGORY => $data['blogCategories'] ?? null,
            BlogArticles::TAG      => $data['blogTags'] ?? null,
            BlogArticles::BLOGGER  => $data['blogBloggers'] ?? null,
            default                => null,
        };
        $items = $list instanceof ElementCollection ? $list->getItems() : [];
        return $items[0] ?? null;
    }

    /** The category, tag or author an «Artículos» names, out of the sample's lists. */
    private static function sourceEntity(array $spec, array $data): mixed {
        $list = match ($spec['source']) {
            BlogArticles::CATEGORY => $data['blogCategories'] ?? null,
            BlogArticles::TAG      => $data['blogTags'] ?? null,
            BlogArticles::BLOGGER  => $data['blogBloggers'] ?? null,
            default                => null,
        };
        foreach ($list instanceof ElementCollection ? $list->getItems() : [] as $item) {
            if ((int) $item->getId() === $spec['id']) {
                return $item;
            }
        }
        return null;
    }

    /** The sample's archive months with the link each one has in the store. */
    private static function archive(array $sample, string $homeUrl): array {
        $out = [];
        foreach (is_array($sample['blogArchive'] ?? null) ? $sample['blogArchive'] : [] as $month) {
            if (is_array($month) && isset($month['year'], $month['month'])) {
                $year   = (int) $month['year'];
                $number = (int) $month['month'];
                $out[]  = ['year' => $year, 'month' => $number, 'url' => BlogLinks::url($homeUrl, BlogLinks::monthRange($year, $number))];
            }
        }
        return $out;
    }

    private static function collection(array $sample, string $key, string $dtoClass): ?ElementCollection {
        return PageRelationResolver::sampleCollection($sample, $key, $dtoClass);
    }

    private static function item(array $sample, string $key, string $dtoClass): mixed {
        return is_array($sample[$key] ?? null) ? new $dtoClass($sample[$key]) : null;
    }

    private static function items(array $sample, string $key, string $dtoClass): array {
        $rows = $sample[$key] ?? [];
        return is_array($rows) ? array_map(static fn(array $row) => new $dtoClass($row), array_values(array_filter($rows, 'is_array'))) : [];
    }
}
