<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits;

use FWK\Core\Controllers\Controller;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\RoutePaths;
use FWK\Enums\LanguageLabels;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Providers\BlogArticlesProvider;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogArticles;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogLinks;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogPostParameters;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogPostSchema;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogPostToc;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CaptchaPlugin;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RenderMode;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetTypeCollector;
use Plugins\ComLogicommerceMagicfront\Core\Services\BlogPageBinder;
use Plugins\ComLogicommerceMagicfront\Dtos\Content\PageDocument;
use Plugins\ComLogicommerceMagicfront\Enums\MagicfrontControllerData;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Catalog\Page\Page;
use SDK\Dtos\Settings\BlogSettings;
use SDK\Enums\BloggerSort;
use SDK\Enums\BlogPostSort;
use SDK\Enums\RouteType;
use SDK\Services\Parameters\Groups\Blog\BloggerParametersGroup;
use SDK\Services\Parameters\Groups\Blog\BlogPostCommentsParametersGroup;
use SDK\Services\Parameters\Groups\Blog\BlogPostParametersGroup;

/**
 * Blog-specific controller helpers shared by the blog route overrides
 * (home / category / post / tag / blogger). Kept apart from {@see MagicfrontTrait}
 * (the general magicfront mixin): a blog controller composes both. Relies on
 * MagicfrontTrait for setMagicfrontBatchData() / setMagicfrontData() and the
 * $pages state, and on the FWK Controller base for getControllerData() /
 * getRoute() / getLanguageSheet().
 *
 * E31 (#5937, contract `blog-5703/contrato.md` §2): the listing's pages, the home's search and archive month, the
 * authors, the archive, and on the post its related posts and products, its comments with their pages, the comment
 * form and the reactions' routes. Each one only when the piece that paints it is on the page (contract rule 4).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits
 */
trait BlogControllerTrait {

    private const BLOG_POSTS = BlogArticlesProvider::ROUTE_POSTS;

    private const BLOG_RECENT_POSTS = 'mffBlogRecentPosts';

    private const BLOG_CATEGORIES = 'mffBlogCategories';

    private const BLOG_BLOGGERS = 'mffBlogBloggers';

    private const BLOG_ARCHIVE_POSTS = 'mffBlogArchivePosts';

    private const BLOG_COMMENTS = 'mffBlogComments';

    // 10, not 5: the blogRecentPosts widget exposes a merchant-editable maxItems (default 5) —
    // the server sends up to this many and the widget slices down to its setting.
    private const BLOG_RECENT_LIMIT = 10;

    /** The authors piece lists the blog's authors, the ones with most posts first; a blog has a handful. */
    private const BLOG_BLOGGERS_LIMIT = 50;

    /** The archive groups the latest posts by month: one request with the API's largest page (contract §2.4). */
    private const BLOG_ARCHIVE_POSTS_LIMIT = 100;

    /** The families whose data is asked only when they are on the page (desglose-piezas.md). */
    private const PIECE_ARCHIVE = 'blogArchive';

    private const PIECE_BLOGGERS = 'blogBloggers';

    private const PIECE_REACTIONS = 'postReactions';

    private const PIECE_COMMENTS = 'postComments';

    private const PIECE_COMMENT_FORM = 'postCommentForm';

    private const PIECE_PRODUCTS = 'postProducts';

    private const PIECE_TOC = 'postToc';

    /** The page's widget tree as the batch sees it (the published blob in the store, the draft in the editor). */
    private array $blogTree = [];

    /**
     * Adds the batch requests shared by every blog listing route: the sidebar
     * recent-posts and categories collections plus the magicfront widget batch.
     * When $postsParams is given, the main post list is fetched too (home =
     * unfiltered, category / tag / blogger = filtered). Call from a blog
     * controller's setBatchData() after parent::setBatchData().
     *
     * The route list asks for the page in `?page` (the store only: in the editor `page` is MagicFront's page id) with
     * the page size of the «Artículos» that lists the route; the home also for the search (`?q`) and the archive month
     * (`?fromDate` / `?toDate`), which only {@see BlogPostParameters} writes as the API reads it. The page size never
     * comes from the address (contract §2.1).
     */
    protected function addBlogBatch(BatchRequests $requests, ?BlogPostParametersGroup $postsParams = null): void {
        // The editor's widgets come with the magicfront batch data, before the requests that depend on them.
        $this->setMagicfrontBatchData($requests);
        $this->blogTree = $this->blogWidgetTree();
        $blogService = Loader::service(Services::BLOG);
        if ($postsParams !== null) {
            $perPage = BlogArticles::routePerPage($this->blogTree);
            if ($perPage !== null) {
                $postsParams->setPerPage($perPage);
            }
            $pageNumber = RenderMode::isPreviewMode() ? 0 : (int) $this->getRequestParam(Parameters::PAGE, false, '0');
            if ($pageNumber > 1) {
                $postsParams->setPage($pageNumber);
            }
            if ($this->isBlogHomeRoute()) {
                $query = $this->blogQuery();
                if ($query !== '') {
                    $postsParams->setQ($query);
                }
                $range = $this->blogDateRange();
                if ($range !== null && $postsParams instanceof BlogPostParameters) {
                    $postsParams->setDayRange($range[BlogLinks::FROM_DATE], $range[BlogLinks::TO_DATE]);
                }
            }
            $blogService->addGetBlogPosts($requests, self::BLOG_POSTS, $postsParams);
        }
        $recent = new BlogPostParametersGroup();
        $recent->setPerPage(self::BLOG_RECENT_LIMIT);
        $recent->setSort(BlogPostSort::PUBLICATIONDATE . '.' . BlogPostSort::SORT_DIRECTION_DESC);
        $blogService->addGetBlogPosts($requests, self::BLOG_RECENT_POSTS, $recent);
        $blogService->addGetBlogCategories($requests, self::BLOG_CATEGORIES);
        if ($this->blogHasPiece(self::PIECE_BLOGGERS)) {
            $bloggers = new BloggerParametersGroup();
            $bloggers->setPerPage(self::BLOG_BLOGGERS_LIMIT);
            $bloggers->setSort(BloggerSort::NUMBEROFPOSTS . '.' . BloggerSort::SORT_DIRECTION_DESC);
            $blogService->addGetBloggers($requests, self::BLOG_BLOGGERS, $bloggers);
        }
        // The archive, out of the canvas only (contract §2.4): there it is grouped from the recent posts.
        if ($this->blogHasPiece(self::PIECE_ARCHIVE) && !RenderMode::isCanvasMode()) {
            $archive = new BlogPostParametersGroup();
            $archive->setPerPage(self::BLOG_ARCHIVE_POSTS_LIMIT);
            $archive->setSort(BlogPostSort::PUBLICATIONDATE . '.' . BlogPostSort::SORT_DIRECTION_DESC);
            $blogService->addGetBlogPosts($requests, self::BLOG_ARCHIVE_POSTS, $archive);
        }
        if ($this->isBlogPostRoute()) {
            $blogService->addGetBlogPostComments($requests, self::BLOG_COMMENTS, $this->getRoute()->getId(), $this->blogCommentsParams());
        }
        (new BlogArticlesProvider())->addBatchFor($requests, $this->blogTree);
    }

    /**
     * Resolves the magicfront widget data and binds the blog data shared by every
     * blog route (post list + sidebar collections + tags + breadcrumb) onto the
     * widget Page DTOs, merged with the per-route $extra. The breadcrumb leaf is the
     * route's CONTROLLER_ITEM (post / category / tag / blogger; blog home has no
     * nameable item so no leaf crumb is added). Call from a blog controller's
     * setData() after parent::setData().
     *
     * A blog page painted on a route that is not its own (the editor shows the page with the blog sample) keeps the
     * sample: the route's data is not the page's.
     *
     * @param array $extra Route-specific bindings (e.g. post / blogCategory); keys win over the shared set.
     */
    protected function bindBlogPage(array $extra = []): void {
        $related = $this->isBlogPostRoute() ? $this->blogRelated() : ['posts' => [], 'products' => []];
        // What «Artículos» with source `related` lists, read by its provider while the page data is set.
        $this->setDataValue(BlogArticlesProvider::RELATED_POSTS, $related['posts']);
        $this->setMagicfrontData();
        if ($this->paintsSampleBlog()) {
            return;
        }
        $session  = $this->getSession();
        $settings = Loader::service(Services::SETTINGS)->getBlogSettings();
        $homeUrl  = BlogArticlesProvider::homeUrl();
        $posts    = $this->getControllerData(self::BLOG_POSTS);
        $recent   = $this->getControllerData(self::BLOG_RECENT_POSTS);
        $data     = $extra + [
            'blogPosts'       => $posts,
            'blogSettings'    => $settings,
            'userLogged'      => $session !== null && $session->isLogged(),
            'blogRecentPosts' => $recent,
            'blogCategories'  => $this->getControllerData(self::BLOG_CATEGORIES),
            'blogTags'        => Loader::service(Services::BLOG)->getAllTags(),
            'breadcrumb'      => $this->mffBlogCrumbs($this->getControllerData(Controller::CONTROLLER_ITEM)),
            'blogHomeUrl'     => $homeUrl,
            'blogQuery'       => $this->isBlogHomeRoute() ? $this->blogQuery() : '',
            'blogDateRange'   => $this->isBlogHomeRoute() ? $this->blogDateRange() : null,
        ];
        if ($posts instanceof ElementCollection) {
            $data['blogPagination'] = $this->blogPagination($posts);
        }
        $bloggers = $this->getControllerData(self::BLOG_BLOGGERS);
        if ($bloggers instanceof ElementCollection) {
            $data['blogBloggers'] = $bloggers;
        }
        if ($this->blogHasPiece(self::PIECE_ARCHIVE)) {
            $data['blogArchive'] = $this->blogArchive($recent, $homeUrl);
        }
        if ($this->isBlogPostRoute()) {
            $postId = (int) $this->getRoute()->getId();
            $data['blogRelatedPosts']    = $related['posts'];
            $data['blogRelatedProducts'] = $related['products'];
            $data = array_merge($data, $this->blogPostBindings($postId, $settings, $extra['post'] ?? null));
        }
        $this->bindBlogData($data);
    }

    /**
     * What a post binds for the pieces on its page. `page.blogPostActions` is read by two of them: the reactions post
     * to its routes and count the visit (hitUrl), and the comments ask the next page at commentsUrl («Ver más
     * comentarios»). With only the comments on the page it was not bound, and their list stayed on its first page
     * (#7060). The routes only compose addresses: nothing is asked to LogiCommerce. `page.postToc`, the subtitles of the
     * post's text ({@see BlogPostToc}), is read from the post the route already has, for the table of contents.
     */
    private function blogPostBindings(int $postId, mixed $settings, mixed $post = null): array {
        $data = [];
        if ($this->blogHasPiece(self::PIECE_REACTIONS) || $this->blogHasPiece(self::PIECE_COMMENTS)) {
            $data['blogPostActions'] = BlogLinks::postActions($postId);
        }
        if ($this->blogHasPiece(self::PIECE_TOC)) {
            $data['postToc'] = BlogPostToc::of(self::postContent($post));
        }
        if ($this->blogHasPiece(self::PIECE_COMMENT_FORM)) {
            $data['blogCommentForm'] = BlogLinks::commentForm(
                $postId,
                $settings instanceof BlogSettings ? (string) $settings->getCommentsMode() : '',
                CaptchaPlugin::store()->active()
            );
        }
        return $data;
    }

    /**
     * What the article page carries once, whatever pieces it has (`overrideContent/Blog/Post`): the visit script, which
     * counts the visit from each visitor's browser because the page is cached for everybody (contract rule 7), and the
     * article's `BlogPosting` JSON-LD. Neither in the editor's canvas; the visit not in the preview tab either, which is
     * the merchant and not a reader. Call from the post controller's setData() after bindBlogPage().
     */
    protected function bindBlogPostHead(mixed $post): void {
        if (RenderMode::isCanvasMode() || !$this->isBlogPostRoute()) {
            return;
        }
        $visit = BlogLinks::visitScript((int) $this->getRoute()->getId(), RenderMode::isPreviewMode());
        if ($visit !== null) {
            $this->setDataValue(MagicfrontControllerData::BLOG_VISIT, $visit);
        }
        $this->setDataValue(MagicfrontControllerData::BLOG_POSTING_JSON_LD, BlogPostSchema::json($post, (string) $this->getRoute()->getCanonical()));
    }

    /** The post's text (`language.content`), '' without one. */
    private static function postContent(mixed $post): string {
        $language = is_object($post) && method_exists($post, 'getLanguage') ? $post->getLanguage() : null;
        return is_object($language) && method_exists($language, 'getContent') ? (string) $language->getContent() : '';
    }

    /**
     * Builds the blog breadcrumb crumbs (home > blog > {item name}) consumed by the
     * blogBreadcrumb widget as page.breadcrumb. Labels come from the language sheet
     * and urls from RoutePaths; the trailing crumbs are resolved from API data. Each
     * crumb is ['label', 'url'] — the field names the breadcrumb widget reads (crumb.label).
     *
     * @return array
     */
    protected function mffBlogCrumbs(mixed $leafItem): array {
        $sheet = $this->getLanguageSheet();
        $crumbs = [
            ['label' => (string) $sheet[LanguageLabels::BREADCRUMB_HOME], 'url' => RoutePaths::getPath(RouteType::HOME)],
            ['label' => (string) $sheet[LanguageLabels::BREADCRUMB_BLOGHOME], 'url' => RoutePaths::getPath(RouteType::BLOG_HOME)],
        ];
        if (is_object($leafItem) && method_exists($leafItem, 'getMainCategoryName')) {
            $catName = (string) $leafItem->getMainCategoryName();
            if ($catName !== '') {
                $crumbs[] = ['label' => $catName, 'url' => ''];
            }
        }
        if (is_object($leafItem) && method_exists($leafItem, 'getLanguage') && $leafItem->getLanguage() !== null) {
            $lang = $leafItem->getLanguage();
            $name = match (true) {
                method_exists($lang, 'getName')  => (string) $lang->getName(),
                method_exists($lang, 'getValue') => (string) $lang->getValue(),
                default                          => '',
            };
            if ($name !== '') {
                $url = method_exists($lang, 'getUrlSeo') ? (string) $lang->getUrlSeo() : '';
                $crumbs[] = ['label' => $name, 'url' => $url];
            }
        }
        return $crumbs;
    }

    /**
     * Binds route-resolved blog data onto every widget Page DTO so blog widgets read
     * it as page.post / page.blogPosts / page.breadcrumb / ... Delegates the tree walk
     * to {@see BlogPageBinder}.
     *
     * @param array $data
     */
    protected function bindBlogData(array $data): void {
        (new BlogPageBinder($data))->applyTo($this->pages);
    }

    /**
     * The widget tree the batch can read: the editor's draft (loaded by setMagicfrontBatchData) or, in the store,
     * the route's published blob — the same one setMagicfrontData paints afterwards ({@see magicfrontPage()} reads
     * it once per request).
     */
    private function blogWidgetTree(): array {
        if (RenderMode::isPreviewMode()) {
            return $this->pages?->getItems() ?? [];
        }
        $page = $this->magicfrontPage();
        $document = $page instanceof Page ? PageDocument::fromJson($page->getLanguage()?->getPageContent()) : null;
        return $document?->toPages()?->getItems() ?? [];
    }

    private function blogHasPiece(string $family): bool {
        return in_array($family, WidgetTypeCollector::fromPages($this->blogTree ?: ($this->pages?->getItems() ?? [])), true);
    }

    private function isBlogHomeRoute(): bool {
        return (string) $this->getRoute()?->getType() === RouteType::BLOG_HOME;
    }

    private function isBlogPostRoute(): bool {
        return (string) $this->getRoute()?->getType() === RouteType::BLOG_POST;
    }

    /**
     * The search of the blog home (`?q`), read through the plugin's one reader of the query ({@see RequestQuery}) with
     * the FWK's text filter, as the other searches of the plugin read theirs: tags out, trimmed ({@see BlogLinks::query()}).
     */
    private function blogQuery(): string {
        return BlogLinks::query(RequestQuery::value(Parameters::Q, RequestQuery::text()));
    }

    /**
     * The archive month of the blog home (`?fromDate` and `?toDate`), or null ({@see BlogLinks::dateRange()}). Read
     * untouched through {@see RequestQuery}: the archive links write `AAAA-MM-DD`, which the FWK's date filters (ATOM)
     * would reject, and BlogLinks keeps only a real day in that shape.
     */
    private function blogDateRange(): ?array {
        return BlogLinks::dateRange(
            RequestQuery::value(Parameters::FROM_DATE, RequestQuery::exact()),
            RequestQuery::value(Parameters::TO_DATE, RequestQuery::exact())
        );
    }

    /**
     * `page.blogPagination` of the route list: its links go to this same address (the path of the request) and keep
     * the search and the archive month.
     */
    private function blogPagination(ElementCollection $posts): array {
        $pagination = $posts->getPagination();
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $kept = [];
        if ($this->isBlogHomeRoute()) {
            $kept[BlogLinks::QUERY] = $this->blogQuery();
            $kept += $this->blogDateRange() ?? [];
        }
        return BlogLinks::pagination(
            $pagination?->getPage() ?? 1,
            $pagination?->getTotalPages() ?? 0,
            $path !== '' ? $path : (string) $this->getRoute()?->getUrl(),
            $kept
        );
    }

    /**
     * `page.blogArchive`: the months of the latest 100 posts (contract §2.4); in the canvas, of the recent posts the
     * page already has (no request of its own), going on backwards up to the archive's months.
     */
    private function blogArchive(mixed $recent, string $homeUrl): array {
        $archive = $this->getControllerData(self::BLOG_ARCHIVE_POSTS);
        if ($archive instanceof ElementCollection) {
            $pagination = $archive->getPagination();
            return BlogLinks::archive($archive->getItems(), $homeUrl, ($pagination?->getTotalPages() ?? 1) <= 1);
        }
        return $recent instanceof ElementCollection ? BlogLinks::archive($recent->getItems(), $homeUrl, false) : [];
    }

    /**
     * The post's related posts and products (contract §2.6): one request for both, only when «Artículos» lists the
     * related posts or the products piece is on the page.
     *
     * @return array{posts: array, products: array}
     */
    private function blogRelated(): array {
        $wantsPosts = false;
        foreach (BlogArticles::instances($this->blogTree) as $instance) {
            if (BlogArticles::spec($instance->getModuleSettings() ?? [])['source'] === BlogArticles::RELATED) {
                $wantsPosts = true;
                break;
            }
        }
        $wantsProducts = $this->blogHasPiece(self::PIECE_PRODUCTS);
        if (!$wantsPosts && !$wantsProducts) {
            return ['posts' => [], 'products' => []];
        }
        $related = Loader::service(Services::BLOG)->getRelatedItems((int) $this->getRoute()->getId());
        $posts = [];
        $products = [];
        foreach ($related instanceof ElementCollection ? $related->getItems() : [] as $group) {
            if (is_object($group) && method_exists($group, 'getPosts')) {
                $posts = array_merge($posts, $group->getPosts());
            }
            if (is_object($group) && method_exists($group, 'getProducts')) {
                $products = array_merge($products, $group->getProducts());
            }
        }
        return ['posts' => $wantsPosts ? $posts : [], 'products' => $wantsProducts ? $products : []];
    }

    /** The first page of comments, with the page size of the comments piece (`perPage`) when it has one. */
    private function blogCommentsParams(): BlogPostCommentsParametersGroup {
        $params = new BlogPostCommentsParametersGroup();
        $params->setPage(1);
        $piece   = self::firstBlogPiece($this->blogTree, self::PIECE_COMMENTS);
        $perPage = $piece !== null ? BlogLinks::commentsPerPage($piece->getModuleSettings() ?? []) : null;
        if ($perPage !== null) {
            $params->setPerPage($perPage);
        }
        return $params;
    }

    /** The first widget of `$family` in the tree, in tree order. */
    private static function firstBlogPiece(array $pages, string $family): ?Page {
        foreach ($pages as $page) {
            if (!$page instanceof Page) {
                continue;
            }
            if ($page->getCustomType() === $family) {
                return $page;
            }
            $child = self::firstBlogPiece($page->getSubpages() ?? [], $family);
            if ($child !== null) {
                return $child;
            }
        }
        return null;
    }
}
