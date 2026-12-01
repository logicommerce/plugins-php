<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Providers;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\RoutePaths;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogArticles;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Enums\RouteType;
use SDK\Services\Parameters\Groups\Blog\BlogPostParametersGroup;

/**
 * «Artículos» (blogListing) with its own source (E31, #5937; contract §2.2): each instance on the page gets ITS posts
 * — the route's list, the post's related ones, the latest, the most read, the best rated, or those of a category, a
 * tag or an author — as `page.blogArticles`, and what they come from as `page.blogArticlesSource`. Both are set on
 * the instance only (not on the whole tree like the route's blog data), since two instances list different posts.
 *
 * On a blog route the requests go in the route's batch ({@see addBatchFor()}, from BlogControllerTrait); anywhere
 * else (a home page with the latest posts) the instance asks when it is attached — never in the canvas (contract rule
 * 3), where the editor's blog sample fills it. Equal specs share one request. An instance that already has its posts
 * — the editor's blog sample sets them — is left alone.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Providers
 */
class BlogArticlesProvider implements WidgetDataProvider {

    /** The route's post list (BlogControllerTrait), what an instance with source `page` lists. */
    public const ROUTE_POSTS = 'mffBlogPosts';

    /** The open post's related posts (BlogPost[]), what an instance with source `related` lists. */
    public const RELATED_POSTS = 'mffBlogRelatedPosts';

    /** Answers asked in this request, by request key (sync asks, not the batch's). */
    private array $fetched = [];

    public function handledTypes(): array {
        return [BlogArticles::FAMILY];
    }

    public function appliesTo(ProviderContext $ctx): bool {
        return $ctx->hasAnyType([BlogArticles::FAMILY]);
    }

    /** The batch goes through {@see addBatchFor()}, which knows the instances before the page tree is loaded. */
    public function addBatch(BatchRequests $requests, ProviderContext $ctx): void {
    }

    /**
     * Adds to the route's batch one request per distinct spec of the instances in `$pages` that need their own
     * posts, plus the category, tag or author each one names (for `page.blogArticlesSource`).
     *
     * @param array $pages the page's widget tree
     */
    public function addBatchFor(BatchRequests $requests, array $pages): void {
        $blogService = Loader::service(Services::BLOG);
        $added = [];
        foreach (BlogArticles::instances($pages) as $instance) {
            $spec = BlogArticles::spec($instance->getModuleSettings() ?? []);
            if (!BlogArticles::fetches($spec)) {
                continue;
            }
            $key = BlogArticles::requestKey($spec);
            if (!isset($added[$key])) {
                $blogService->addGetBlogPosts($requests, $key, $this->params($spec));
                $added[$key] = true;
            }
            $entityKey = self::entityKey($spec);
            if ($entityKey !== null && !isset($added[$entityKey])) {
                match ($spec['source']) {
                    BlogArticles::CATEGORY => $blogService->addGetBlogCategory($requests, $entityKey, $spec['id']),
                    BlogArticles::TAG      => $blogService->addGetTag($requests, $entityKey, $spec['id']),
                    BlogArticles::BLOGGER  => $blogService->addGetBlogger($requests, $entityKey, $spec['id']),
                };
                $added[$entityKey] = true;
            }
        }
    }

    public function attach(?ElementCollection $pages, ProviderContext $ctx): void {
        $instances = BlogArticles::instances($pages?->getItems() ?? []);
        if ($instances === []) {
            return;
        }
        $route         = $ctx->route();
        $currentPostId = $route !== null && (string) $route->getType() === RouteType::BLOG_POST ? (int) $route->getId() : 0;
        $homeUrl       = self::homeUrl();
        foreach ($instances as $instance) {
            if ($instance->getBlogArticles() !== null) {
                continue;
            }
            $spec     = BlogArticles::spec($instance->getModuleSettings() ?? []);
            $articles = $this->articles($spec, $ctx, $currentPostId);
            if ($articles === null) {
                continue;
            }
            $instance->setBlogArticles($articles);
            $instance->setBlogArticlesSource(BlogArticles::sourceInfo($this->entity($spec, $ctx), $homeUrl));
        }
    }

    public function sharedData(ProviderContext $ctx): array {
        return [];
    }

    /** The blog home's address, where the sources without a category, tag or author send their «Ver todos». */
    public static function homeUrl(): string {
        try {
            return (string) RoutePaths::getPath(RouteType::BLOG_HOME);
        } catch (\Throwable) {
            return '';
        }
    }

    /** The instance's posts; null in the canvas when they would need a request of their own. */
    private function articles(array $spec, ProviderContext $ctx, int $currentPostId): ?ElementCollection {
        if ($spec['source'] === BlogArticles::PAGE) {
            $list = $ctx->getData(self::ROUTE_POSTS);
            if (!$list instanceof ElementCollection) {
                return new ElementCollection(['items' => []]);
            }
            // The route's own list, with its pagination, unless the instance cuts it.
            $items = BlogArticles::trim($spec, $list->getItems(), $currentPostId);
            return count($items) === count($list->getItems()) ? $list : new ElementCollection(['items' => $items]);
        }
        if ($spec['source'] === BlogArticles::RELATED) {
            $related = $ctx->getData(self::RELATED_POSTS);
            return new ElementCollection(['items' => BlogArticles::trim($spec, is_array($related) ? $related : [], $currentPostId)]);
        }
        if (!BlogArticles::fetches($spec)) {
            return new ElementCollection(['items' => []]);
        }
        $key  = BlogArticles::requestKey($spec);
        $list = $ctx->getData($key);
        // Not in the batch, or answered there with an error ({@see BlogArticles::isList()}): asked on its own.
        if (!BlogArticles::isList($list)) {
            // In the canvas no piece asks the API (contract rule 3): what the route's batch did not bring, the
            // editor's blog sample fills afterwards (MagicfrontTrait::attachBlogSampleArticles).
            if ($ctx->canvasMode()) {
                return null;
            }
            $this->fetched[$key] ??= Loader::service(Services::BLOG)->getBlogPosts($this->params($spec));
            $list = $this->fetched[$key];
        }
        $items = $list instanceof ElementCollection ? $list->getItems() : [];
        return new ElementCollection(['items' => BlogArticles::trim($spec, $items, $currentPostId)]);
    }

    /** The category, tag or author the spec names, from the batch or asked now; null for the other sources. */
    private function entity(array $spec, ProviderContext $ctx): mixed {
        $key = self::entityKey($spec);
        if ($key === null) {
            return null;
        }
        $entity = $ctx->getData($key);
        if ($entity === null && !$ctx->canvasMode()) {
            $blogService = Loader::service(Services::BLOG);
            $this->fetched[$key] ??= match ($spec['source']) {
                BlogArticles::CATEGORY => $blogService->getBlogCategory($spec['id']),
                BlogArticles::TAG      => $blogService->getTag($spec['id']),
                BlogArticles::BLOGGER  => $blogService->getBlogger($spec['id']),
            };
            $entity = $this->fetched[$key];
        }
        return $entity;
    }

    private static function entityKey(array $spec): ?string {
        return isset(BlogArticles::ID_SETTING[$spec['source']]) && $spec['id'] > 0
            ? 'mffBlogArticlesSource_' . $spec['source'] . '_' . $spec['id']
            : null;
    }

    private function params(array $spec): BlogPostParametersGroup {
        $params = new BlogPostParametersGroup();
        $params->setPerPage(BlogArticles::askedCount($spec));
        $params->setSort(BlogArticles::sort($spec));
        match ($spec['source']) {
            BlogArticles::CATEGORY => $params->setCategoryId($spec['id']),
            BlogArticles::TAG      => $params->setTagId($spec['id']),
            BlogArticles::BLOGGER  => $params->setBloggerId($spec['id']),
            default                => null,
        };
        return $params;
    }
}
