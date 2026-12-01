<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use SDK\Core\Dtos\ElementCollection;

/**
 * What one «Artículos» (blogListing) asks for, read from its own settings (E31, #5937; contract §2.2): which posts
 * (`source`), of which category, tag or author, in which order, how many, whether the open post is left out and how
 * many of the first ones it skips (the ones a featured section above already shows).
 * Pure: the store provider turns a spec into an API request ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\BlogArticlesProvider})
 * and the editor sample picks the same posts out of the sample ({@see select()}), so both read one rule.
 *
 * A blogListing@1 has none of these settings: its spec is `page`, the listing of the route, which is what it shows.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogArticles {

    /** The family of «Artículos». */
    public const FAMILY = 'blogListing';

    public const PAGE = 'page';

    public const CATEGORY = 'category';

    public const TAG = 'tag';

    public const BLOGGER = 'blogger';

    public const LATEST = 'latest';

    public const MOST_READ = 'mostRead';

    public const TOP_RATED = 'topRated';

    public const RELATED = 'related';

    public const SOURCES = [self::PAGE, self::CATEGORY, self::TAG, self::BLOGGER, self::LATEST, self::MOST_READ, self::TOP_RATED, self::RELATED];

    /** The setting that names the chosen category, tag or author of each source that has one. */
    public const ID_SETTING = [self::CATEGORY => 'categoryId', self::TAG => 'tagId', self::BLOGGER => 'bloggerId'];

    public const ORDERS = ['date', 'hits', 'rate'];

    /** The order of the sources that have no choice of order. */
    public const SOURCE_ORDER = [self::LATEST => 'date', self::MOST_READ => 'hits', self::TOP_RATED => 'rate'];

    /** 1 to 24 posts (contract §2.2); without a count, what the widget ships with. */
    public const MAX_COUNT = 24;

    public const DEFAULT_COUNT = 6;

    /**
     * 0 to 12 posts skipped at the start (the setting `skip`), so a section does not repeat the ones a featured
     * section above already shows. Never on `page`: the route's list is paged, and skipping would shift every page.
     */
    public const MAX_SKIP = 12;

    /**
     * `{source, id, order, count, excludeCurrent, skip}`. An unknown source is `page`. A category, tag or author source
     * without its id keeps the source with id 0: it lists nothing until the merchant picks one, instead of
     * silently listing something else. `count` is null for `page` without a count (the route's own page size).
     * `skip` is 0 for `page` and for an instance saved before the setting existed (what it showed then).
     *
     * @param array $settings the instance's moduleSettings
     */
    public static function spec(array $settings): array {
        $source = (string) ($settings['source'] ?? '');
        $source = in_array($source, self::SOURCES, true) ? $source : self::PAGE;
        $order  = self::SOURCE_ORDER[$source] ?? (string) ($settings['order'] ?? '');
        $count  = (int) ($settings['count'] ?? 0);
        $skip   = $source === self::PAGE ? 0 : min(max(0, (int) ($settings['skip'] ?? 0)), self::MAX_SKIP);
        return [
            'source'         => $source,
            'id'             => isset(self::ID_SETTING[$source]) ? max(0, (int) ($settings[self::ID_SETTING[$source]] ?? 0)) : 0,
            'order'          => in_array($order, self::ORDERS, true) ? $order : 'date',
            'count'          => $count > 0 ? min($count, self::MAX_COUNT) : ($source === self::PAGE ? null : self::DEFAULT_COUNT),
            'excludeCurrent' => self::truthy($settings['excludeCurrent'] ?? false),
            'skip'           => $skip,
        ];
    }

    /** Whether the spec needs its own request (not the route's list, not the post's related ones, not an unpicked id). */
    public static function fetches(array $spec): bool {
        if ($spec['source'] === self::PAGE || $spec['source'] === self::RELATED) {
            return false;
        }
        return !isset(self::ID_SETTING[$spec['source']]) || $spec['id'] > 0;
    }

    /**
     * Whether an answer to an instance's own request is a list to paint (#9898, F-931). One with an error is not an
     * empty list: the SDK turns an answer the batch did not bring, or a failed one, into an empty collection carrying
     * its error, and the section went quiet with a blog full of posts. The provider asks it again on its own.
     */
    public static function isList(mixed $answer): bool {
        return $answer instanceof ElementCollection && $answer->getError() === null;
    }

    /**
     * Requests of equal specs are shared (contract §2.2): the key of what the API is asked. One more post is asked
     * when the open post may have to be left out, and `skip` more for the ones skipped, so the list still has `count`
     * posts. Specs that ask the same posts share the request even when they cut it differently.
     */
    public static function requestKey(array $spec): string {
        return 'mffBlogArticles_' . $spec['source'] . '_' . $spec['id'] . '_' . $spec['order'] . '_' . self::askedCount($spec);
    }

    public static function askedCount(array $spec): int {
        return (int) $spec['count'] + ($spec['excludeCurrent'] ? 1 : 0) + (int) ($spec['skip'] ?? 0);
    }

    /** The API sort of the spec (`BlogPostSort` value + direction). */
    public static function sort(array $spec): string {
        return match ($spec['order']) {
            'hits'  => 'HITS.DESC',
            'rate'  => 'RATE.DESC',
            default => 'PUBLICATIONDATE.DESC',
        };
    }

    /**
     * The posts of the spec out of `$posts` — what the editor sample does instead of asking the API: filtered by the
     * category, tag or author, ordered, without the open post when asked, without the first `skip`, and cut to `count`.
     *
     * @param array $posts BlogPost DTOs (or arrays) the spec picks from
     * @return array
     */
    public static function select(array $spec, array $posts, int $currentPostId = 0): array {
        if (isset(self::ID_SETTING[$spec['source']])) {
            $posts = array_values(array_filter($posts, static fn($post): bool => self::belongs($spec, $post)));
        }
        if ($spec['source'] !== self::PAGE && $spec['source'] !== self::RELATED) {
            $field = ['hits' => 'hits', 'rate' => 'rating'][$spec['order']] ?? null;
            if ($field !== null) {
                usort($posts, static fn($a, $b): int => self::field($b, $field) <=> self::field($a, $field));
            }
        }
        return self::trim($spec, $posts, $currentPostId);
    }

    /**
     * Without the open post when the spec asks, then without the first `skip`, and cut to `count` (a `page` spec
     * without count keeps them all). The open post goes first, so a featured section and the grid below it that
     * skips as many as it shows still do not meet on a post page.
     */
    public static function trim(array $spec, array $posts, int $currentPostId = 0): array {
        if ($spec['excludeCurrent'] && $currentPostId > 0) {
            $posts = array_values(array_filter($posts, static fn($post): bool => (int) self::field($post, 'id') !== $currentPostId));
        }
        $skip = (int) ($spec['skip'] ?? 0);
        return $spec['count'] === null ? array_slice(array_values($posts), $skip) : array_slice(array_values($posts), $skip, $spec['count']);
    }

    /**
     * Every «Artículos» of the tree, in tree order.
     *
     * @param array $pages
     * @return PluginPage[]
     */
    public static function instances(array $pages): array {
        $out = [];
        foreach ($pages as $page) {
            if (!$page instanceof PluginPage) {
                continue;
            }
            if ($page->getCustomType() === self::FAMILY) {
                $out[] = $page;
            }
            $out = array_merge($out, self::instances($page->getSubpages() ?? []));
        }
        return $out;
    }

    /**
     * The route listing's page size: the count of the first «Artículos» that lists the route (`page`), like
     * `listingPerPage` does with productList. Null without one, and the API's page size stays.
     *
     * @param array $pages
     */
    public static function routePerPage(array $pages): ?int {
        return self::routeCount(array_map(static fn(PluginPage $instance): array => $instance->getModuleSettings() ?? [], self::instances($pages)));
    }

    /**
     * {@see routePerPage()} over the settings of every «Artículos», in tree order: the editor's sample pages its route
     * list with it (BlogSample, and the renderer of the editor, which walks arrays instead of pages), so the canvas
     * shows as many posts as the store.
     *
     * @param array $settingsList moduleSettings of each «Artículos»
     */
    public static function routeCount(array $settingsList): ?int {
        foreach ($settingsList as $settings) {
            $spec = self::spec(is_array($settings) ? $settings : []);
            if ($spec['source'] === self::PAGE && $spec['count'] !== null) {
                return $spec['count'];
            }
        }
        return null;
    }

    /**
     * `page.blogArticlesSource`: `{name, url}` of what the posts come from, for the section's title and its «Ver
     * todos». A category, tag or author: its name and address. Any other source: the blog home, without a name (the
     * merchant writes the title).
     */
    public static function sourceInfo(mixed $entity, string $homeUrl): array {
        $name = self::entityName($entity);
        $url  = self::entityUrl($entity);
        return $name === '' && $url === '' ? ['name' => '', 'url' => $homeUrl] : ['name' => $name, 'url' => $url];
    }

    /**
     * The name of a blog category, tag, author or post as the store shows it: a category or a post, `language.name`;
     * a tag, `language.value` (or its own `value` when empty); an author, its own `name`. '' for anything else.
     */
    public static function entityName(mixed $entity): string {
        $language = self::field($entity, 'language');
        foreach ([[$language, 'name'], [$language, 'value'], [$entity, 'value'], [$entity, 'name']] as [$item, $field]) {
            $value = self::field($item, $field);
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        return '';
    }

    /** The id of a blog category, tag, author or post (a DTO or an array). */
    public static function idOf(mixed $entity): int {
        return (int) self::field($entity, 'id');
    }

    /** The address of a blog category, tag, author or post: `language.urlSeo`, or the author's own `urlSeo`. */
    public static function entityUrl(mixed $entity): string {
        foreach ([self::field($entity, 'language'), $entity] as $item) {
            $value = self::field($item, 'urlSeo');
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        return '';
    }

    private static function belongs(array $spec, mixed $post): bool {
        return match ($spec['source']) {
            self::CATEGORY => (int) self::field($post, 'mainCategory') === $spec['id'],
            self::BLOGGER  => (int) self::field(self::field($post, 'blogger'), 'id') === $spec['id'],
            self::TAG      => in_array($spec['id'], array_map(static fn($tag): int => (int) self::field($tag, 'id'), (array) self::field($post, 'tags')), true),
            default        => true,
        };
    }

    private static function field(mixed $item, string $name): mixed {
        if (is_array($item)) {
            return $item[$name] ?? null;
        }
        $getter = 'get' . ucfirst($name);
        return is_object($item) && method_exists($item, $getter) ? $item->$getter() : null;
    }

    private static function truthy(mixed $value): bool {
        return $value === true || $value === 1 || (is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true));
    }
}
