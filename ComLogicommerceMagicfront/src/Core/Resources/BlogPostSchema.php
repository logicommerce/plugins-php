<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The article's structured data (schema.org `BlogPosting`, JSON-LD), emitted ONCE per article page by the plugin
 * (`overrideContent/Blog/Post`), never by a piece: a page can have the title, the photo and the author in different
 * pieces, or none of them, and two pieces would say it twice. Neither the FWK (`SeoItems`: metatags, Open Graph and
 * canonical only) nor the store theme emit it on a MagicFront article: the themes that describe the post do it inside
 * their own `Content/Blog/Post` template (microdata), which MagicFront's page replaces.
 *
 * What it says is what the API gives, nothing deduced: the title, the publication date, the author, the post's
 * images and the article's address. The API has no date of the last change, so `dateModified` is the publication
 * date (Google recommends the field; without a change it is the same day).
 *
 * Pure: no FWK, no SDK — a BlogPost DTO or the same data as an array.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogPostSchema {

    /**
     * The `BlogPosting` of `$post`, or null without a title (no post: the editor's sample).
     *
     * @param mixed $post a BlogPost DTO, or an array in its shape
     * @param string $pageUrl the article's canonical address (the route's), absolute; '' = the post's own `urlSeo`
     */
    public static function of(mixed $post, string $pageUrl): ?array {
        $language = self::field($post, 'language');
        $headline = trim((string) (self::field($language, 'name') ?? ''));
        if ($headline === '') {
            return null;
        }
        $url = $pageUrl !== '' ? $pageUrl : (string) (self::field($language, 'urlSeo') ?? '');
        $schema = [
            '@context' => 'https://schema.org',
            '@type'    => 'BlogPosting',
            'headline' => $headline,
        ];
        if ($url !== '') {
            $schema['mainEntityOfPage'] = ['@type' => 'WebPage', '@id' => $url];
            $schema['url'] = $url;
        }
        $published = self::date(self::field($post, 'publicationDate'));
        if ($published !== null) {
            $schema['datePublished'] = $published;
            $schema['dateModified']  = $published;
        }
        $author = self::author(self::field($post, 'blogger'), $url);
        if ($author !== null) {
            $schema['author'] = $author;
        }
        $images = [];
        foreach ([self::field($post, 'largeImage'), self::field($language, 'largeTitleImage'), self::field($post, 'smallImage')] as $image) {
            $image = self::absolute((string) ($image ?? ''), $url);
            if ($image !== '' && !in_array($image, $images, true)) {
                $images[] = $image;
            }
        }
        if ($images !== []) {
            $schema['image'] = $images;
        }
        return $schema;
    }

    /**
     * The `<script type="application/ld+json">` body of `$post`, or '' without one. `JSON_HEX_TAG`: a title with
     * `</script>` cannot close the tag it is printed in.
     */
    public static function json(mixed $post, string $pageUrl): string {
        $schema = self::of($post, $pageUrl);
        if ($schema === null) {
            return '';
        }
        $json = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        return $json === false ? '' : $json;
    }

    /** `{@type: Person, name, url?}` of the post's author; null without a name. */
    private static function author(mixed $blogger, string $base): ?array {
        $name = trim((string) (self::field($blogger, 'name') ?? ''));
        if ($name === '') {
            return null;
        }
        $author = ['@type' => 'Person', 'name' => $name];
        $url = self::absolute((string) (self::field($blogger, 'urlSeo') ?? ''), $base);
        if ($url !== '') {
            $author['url'] = $url;
        }
        return $author;
    }

    /** ISO 8601 of a SDK `Date` (its `getDateTime()`), a DateTimeInterface or a string the API sends; null otherwise. */
    private static function date(mixed $date): ?string {
        if (is_object($date) && method_exists($date, 'getDateTime')) {
            $date = $date->getDateTime();
        }
        if ($date instanceof \DateTimeInterface) {
            return $date->format(\DATE_ATOM);
        }
        if (is_string($date) && $date !== '') {
            try {
                return (new \DateTimeImmutable($date))->format(\DATE_ATOM);
            } catch (\Exception) {
                return null;
            }
        }
        return null;
    }

    /**
     * `$url` absolute: as it is when it already is; `//host/…` with the scheme of `$base`; `/path` on the scheme and
     * host of `$base`. '' when it cannot be made absolute (structured data only takes absolute addresses).
     */
    public static function absolute(string $url, string $base): string {
        $url = trim($url);
        if ($url === '' || preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }
        $scheme = (string) (parse_url($base, PHP_URL_SCHEME) ?? '');
        $host   = (string) (parse_url($base, PHP_URL_HOST) ?? '');
        if ($scheme === '' || $host === '') {
            return '';
        }
        if (str_starts_with($url, '//')) {
            return $scheme . ':' . $url;
        }
        $port = parse_url($base, PHP_URL_PORT);
        return $scheme . '://' . $host . ($port !== null && $port !== false ? ':' . $port : '') . '/' . ltrim($url, '/');
    }

    private static function field(mixed $item, string $name): mixed {
        if (is_array($item)) {
            return $item[$name] ?? null;
        }
        $getter = 'get' . ucfirst($name);
        return is_object($item) && method_exists($item, $getter) ? $item->$getter() : null;
    }
}
