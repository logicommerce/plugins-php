<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * What a visitor already did on the blog's posts (E31, #5937; contract §2.6): one vote per post and visitor, kept in a
 * cookie, since the page is cached for everybody (rule 7) and the store has no account for an anonymous visitor. The
 * second click on «me gusta» takes it back; «me gusta» after «no me gusta» changes the vote; a post is rated once.
 * Pure: the handler reads and writes the cookie and asks the API for the calls this class says.
 *
 * The cookie, `mffBlogVotes`, holds `<postId>:<flags>` entries (`l` liked, `d` disliked, `r` rated) joined by `.`. It
 * goes through the SDK's cookie queue, which makes it HttpOnly: the reactions piece learns the visitor's state from
 * the routes' answers (a GET to any of them reads it without voting), never from the cookie.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogVotes {

    public const COOKIE = 'mffBlogVotes';

    /** The posts the cookie remembers, the latest voted kept. */
    public const MAX_POSTS = 200;

    public const LIKE = 'like';

    public const DISLIKE = 'dislike';

    public const RATE = 'rate';

    /** The API calls of a vote (`BlogService` methods). */
    public const CALL_LIKE = 'postLike';

    public const CALL_DELETE_LIKE = 'postDeleteLike';

    public const CALL_DISLIKE = 'postDislike';

    public const CALL_DELETE_DISLIKE = 'postDeleteDislike';

    public const CALL_RATE = 'postRate';

    /**
     * The cookie read: `[postId => flags]`. Anything that is not an entry is skipped.
     *
     * @return array<int, string>
     */
    public static function parse(mixed $raw): array {
        $state = [];
        foreach (is_string($raw) ? explode('.', $raw) : [] as $entry) {
            if (preg_match('/^(\d{1,12}):([ldr]{1,3})$/', $entry, $m) === 1 && (int) $m[1] > 0) {
                $state[(int) $m[1]] = self::normalize($m[2]);
            }
        }
        return $state;
    }

    /** @param array<int, string> $state */
    public static function serialize(array $state): string {
        $state   = array_slice(array_filter($state, static fn(string $flags): bool => $flags !== ''), -self::MAX_POSTS, null, true);
        $entries = [];
        foreach ($state as $postId => $flags) {
            $entries[] = $postId . ':' . $flags;
        }
        return implode('.', $entries);
    }

    /**
     * The visitor's `$action` on `$postId`: the new state and the API calls, in order. A rating already given makes no
     * call (the API would count it twice).
     *
     * @param array<int, string> $state
     * @return array{state: array<int, string>, calls: string[]}
     */
    public static function apply(array $state, int $postId, string $action): array {
        $flags = $state[$postId] ?? '';
        $calls = [];
        $has   = static fn(string $flag): bool => str_contains($flags, $flag);
        switch ($action) {
            case self::LIKE:
                if ($has('l')) {
                    $calls[] = self::CALL_DELETE_LIKE;
                    $flags   = str_replace('l', '', $flags);
                } else {
                    if ($has('d')) {
                        $calls[] = self::CALL_DELETE_DISLIKE;
                        $flags   = str_replace('d', '', $flags);
                    }
                    $calls[] = self::CALL_LIKE;
                    $flags  .= 'l';
                }
                break;
            case self::DISLIKE:
                if ($has('d')) {
                    $calls[] = self::CALL_DELETE_DISLIKE;
                    $flags   = str_replace('d', '', $flags);
                } else {
                    if ($has('l')) {
                        $calls[] = self::CALL_DELETE_LIKE;
                        $flags   = str_replace('l', '', $flags);
                    }
                    $calls[] = self::CALL_DISLIKE;
                    $flags  .= 'd';
                }
                break;
            case self::RATE:
                if (!$has('r')) {
                    $calls[] = self::CALL_RATE;
                    $flags  .= 'r';
                }
                break;
        }
        unset($state[$postId]);
        $flags = self::normalize($flags);
        if ($flags !== '') {
            $state[$postId] = $flags;
        }
        return ['state' => $state, 'calls' => $calls];
    }

    /**
     * `{liked, disliked, rated}` of the visitor on `$postId`.
     *
     * @param array<int, string> $state
     */
    public static function of(array $state, int $postId): array {
        $flags = $state[$postId] ?? '';
        return ['liked' => str_contains($flags, 'l'), 'disliked' => str_contains($flags, 'd'), 'rated' => str_contains($flags, 'r')];
    }

    /**
     * Whether the request comes from the store's own pages: its `Origin`, or else its `Referer`, has the host the
     * request was made to. Neither = not from a page (a script elsewhere, a crafted form).
     */
    public static function sameOrigin(?string $origin, ?string $referer, string $host): bool {
        $host = strtolower(trim($host));
        if ($host === '') {
            return false;
        }
        foreach ([$origin, $referer] as $source) {
            if (is_string($source) && trim($source) !== '' && strtolower(trim($source)) !== 'null') {
                $parts = parse_url(trim($source));
                $from  = strtolower((string) ($parts['host'] ?? ''));
                if (isset($parts['port'])) {
                    $from .= ':' . $parts['port'];
                }
                return $from !== '' && ($from === $host || self::withoutDefaultPort($from) === self::withoutDefaultPort($host));
            }
        }
        return false;
    }

    /** A rating the API takes: a whole number from 0 to 5; null otherwise. */
    public static function rating(mixed $value): ?int {
        if (is_int($value) || (is_string($value) && preg_match('/^\d$/', trim($value)) === 1)) {
            $rating = (int) $value;
            return $rating >= 0 && $rating <= 5 ? $rating : null;
        }
        return null;
    }

    private static function normalize(string $flags): string {
        return implode('', array_values(array_intersect(['l', 'd', 'r'], str_split($flags))));
    }

    private static function withoutDefaultPort(string $host): string {
        return preg_replace('/:(80|443)$/', '', $host) ?? $host;
    }
}
