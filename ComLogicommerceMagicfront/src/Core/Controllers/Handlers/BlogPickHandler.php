<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Response;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogArticles;
use SDK\Core\Dtos\ElementCollection;
use SDK\Services\Parameters\Groups\Blog\BlogCategoryParametersGroup;
use SDK\Services\Parameters\Groups\Blog\BloggerParametersGroup;
use SDK\Services\Parameters\Groups\Blog\BlogPostParametersGroup;
use SDK\Services\Parameters\Groups\Blog\BlogTagParametersGroup;

/**
 * The list the editor picks a real post, category, tag or author from (E31, #5937; contract §4.2): read-only and with
 * nobody's data — what the public blog shows —, so it answers outside the canvas too. One handler for the four kinds,
 * told apart by `type` (Varnish would strip a `kind` parameter): `mffBlogPickPosts`, `mffBlogPickCategories`,
 * `mffBlogPickTags`, `mffBlogPickBloggers`.
 *
 * Request: `q` (posts and categories; tags and authors are short lists without search), `page`, `perPage` (50 at
 * most: each page is a request to LogiCommerce) and `id` (just that one). Answer, in the session's language:
 * `{items: [{id, name, urlSeo}], pagination: {page, perPage, totalItems}}`.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers
 */
class BlogPickHandler extends AbstractPluginRouteHandler {

    public const TYPE_POSTS = 'mffBlogPickPosts';

    public const TYPE_CATEGORIES = 'mffBlogPickCategories';

    public const TYPE_TAGS = 'mffBlogPickTags';

    public const TYPE_BLOGGERS = 'mffBlogPickBloggers';

    public const MAX_PER_PAGE = 50;

    public const DEFAULT_PER_PAGE = 20;

    public function supports(string $type): bool {
        return in_array($type, [self::TYPE_POSTS, self::TYPE_CATEGORIES, self::TYPE_TAGS, self::TYPE_BLOGGERS], true);
    }

    public function isRawResponse(): bool {
        return true;
    }

    public function getRawResponseContentType(): ?string {
        return 'application/json; charset=' . \CHARSET;
    }

    public function getRawResponseContent(ComLogicommerceMagicfrontController $controller): ?string {
        Response::addHeader('Cache-Control: no-store, private');
        $type    = (string) ($controller->getRequestParamValue(Parameters::TYPE, false) ?? '');
        $id      = (int) ($controller->getRequestParamValue(Parameters::ID, false) ?? 0);
        $query   = trim((string) ($controller->getRequestParamValue(Parameters::Q, false) ?? ''));
        $page    = max(1, (int) ($controller->getRequestParamValue(Parameters::PAGE, false) ?? 1));
        $perPage = self::perPage($controller->getRequestParamValue(Parameters::PER_PAGE, false));
        try {
            $found = $id > 0 ? $this->one($type, $id) : $this->list($type, $query, $page, $perPage);
            return json_encode(self::shape($found, $page, $perPage), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\Throwable $e) {
            return json_encode(self::shape(null, $page, $perPage));
        }
    }

    /** `perPage` asked, between 1 and {@see MAX_PER_PAGE}; {@see DEFAULT_PER_PAGE} without one. */
    public static function perPage(mixed $asked): int {
        $perPage = (int) $asked;
        return $perPage > 0 ? min($perPage, self::MAX_PER_PAGE) : self::DEFAULT_PER_PAGE;
    }

    /**
     * The answer: each item's id, the name the store shows and its address ({@see BlogArticles::entityName()} /
     * {@see BlogArticles::entityUrl()}); the pagination of the API, or of the single item.
     *
     * @param ElementCollection|object|null $found
     */
    public static function shape(mixed $found, int $page, int $perPage): array {
        $items = $found instanceof ElementCollection ? $found->getItems() : ($found !== null ? [$found] : []);
        $out = [];
        foreach ($items as $item) {
            $id = is_object($item) && method_exists($item, 'getId') ? (int) $item->getId() : 0;
            if ($id > 0) {
                $out[] = ['id' => $id, 'name' => BlogArticles::entityName($item), 'urlSeo' => BlogArticles::entityUrl($item)];
            }
        }
        $pagination = $found instanceof ElementCollection ? $found->getPagination() : null;
        return [
            'items'      => $out,
            'pagination' => [
                'page'       => $pagination?->getPage() ?? ($found instanceof ElementCollection ? $page : 1),
                'perPage'    => $pagination?->getPerPage() ?? ($found instanceof ElementCollection ? $perPage : count($out)),
                'totalItems' => $pagination?->getTotalItems() ?? count($out),
            ],
        ];
    }

    private function one(string $type, int $id): mixed {
        $blog = Loader::service(Services::BLOG);
        $item = match ($type) {
            self::TYPE_POSTS      => $blog->getBlogPost($id),
            self::TYPE_CATEGORIES => $blog->getBlogCategory($id),
            self::TYPE_TAGS       => $blog->getTag($id),
            self::TYPE_BLOGGERS   => $blog->getBlogger($id),
            default               => null,
        };
        return is_object($item) && method_exists($item, 'getError') && $item->getError() !== null ? null : $item;
    }

    private function list(string $type, string $query, int $page, int $perPage): ?ElementCollection {
        $blog = Loader::service(Services::BLOG);
        $params = match ($type) {
            self::TYPE_POSTS      => new BlogPostParametersGroup(),
            self::TYPE_CATEGORIES => new BlogCategoryParametersGroup(),
            self::TYPE_TAGS       => new BlogTagParametersGroup(),
            self::TYPE_BLOGGERS   => new BloggerParametersGroup(),
            default               => null,
        };
        if ($params === null) {
            return null;
        }
        $params->setPage($page);
        $params->setPerPage($perPage);
        if ($query !== '' && method_exists($params, 'setQ')) {
            $params->setQ($query);
        }
        return match ($type) {
            self::TYPE_POSTS      => $blog->getBlogPosts($params),
            self::TYPE_CATEGORIES => $blog->getBlogCategories($params),
            self::TYPE_TAGS       => $blog->getTags($params),
            self::TYPE_BLOGGERS   => $blog->getBloggers($params),
        };
    }
}
