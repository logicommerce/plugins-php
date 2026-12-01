<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use SDK\Core\Resources\Cookie;

/**
 * Magicfront's plugin-scoped token storage.
 *
 * Backed by FWK's Cookie queue: Cookie::set stages the value and
 * Response::beforeOutput() flushes it via Cookie::send(), which runs AFTER
 * Session::startWritableSession's header_remove("Set-Cookie") has already
 * scrubbed the framework's session bootstrap header. That ordering is what
 * lets the Set-Cookie actually reach the browser and makes the token
 * available on the very first page load's CSS/JS subresource requests —
 * session storage couldn't guarantee that because the session cookie is
 * bootstrapped asynchronously via GetSessionController, which always lost
 * the race against synchronous <link>/<script> requests on first visit.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
class MagicfrontToken {

    public const MF_TOKEN = 'mfToken';

    /** Seconds a token still counts after its `exp`, for the clock difference between the store and the API. */
    private const CLOCK_LEEWAY = 60;

    /**
     * The token this request authenticates with: of the cookie's and the URL's, the one that expires LATER.
     *
     * Cookie first was wrong whenever the editor opened a page with a fresh `?mfToken=` while the cookie still
     * held an expired one: the Twig initializer fetches the page's header/footer (`/chrome/{id}`) BEFORE the
     * controller stages the URL token, so that fetch went out with the expired cookie, got a 401 and the page
     * painted without header and footer, silently. Taking the later expiry makes the answer independent of that
     * order, and a stale URL (a tab reloaded with an old token) still loses to a fresh cookie.
     */
    public static function getToken(): ?string {
        $cookie = Cookie::get(self::MF_TOKEN);
        $cookie = is_string($cookie) ? self::usable($cookie) : null;
        // The cookie is only persisted inside the canvas iframe, so a standalone preview request (top document)
        // authenticates itself from its own query token.
        $param = self::queryToken();
        if ($cookie === null || $param === null || $cookie === $param) {
            return $param ?? $cookie;
        }
        return self::expiresAt($param) >= self::expiresAt($cookie) ? $param : $cookie;
    }

    /** The token the URL carries (`?mfToken=`), untouched, or null when there is none or it is not usable. */
    public static function queryToken(): ?string {
        return self::usable(RequestQuery::value(self::MF_TOKEN, RequestQuery::exact()));
    }

    /**
     * The token when it reads as a JWT that has not expired, else null: a made-up or stale `mfToken` (a shared preview
     * link) is no token, so the page paints as the store does instead of an empty editor body. Not a check of the
     * signature: the API still verifies every token it is sent. CLOCK_LEEWAY keeps a store server whose clock runs
     * ahead of the API's from dropping a token the API still accepts.
     */
    private static function usable(?string $token): ?string {
        return $token !== null && self::expiresAt($token) + self::CLOCK_LEEWAY > time() ? $token : null;
    }

    /**
     * The `exp` claim of a JWT, read without verifying it (the API verifies; this only chooses which of two
     * tokens to send). An unreadable token counts as already expired.
     */
    private static function expiresAt(string $jwt): int {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return 0;
        }
        $payload = base64_decode(strtr($parts[1], '-_', '+/'), true);
        if ($payload === false) {
            return 0;
        }
        $claims = json_decode($payload, true);
        return is_array($claims) && isset($claims['exp']) && is_numeric($claims['exp']) ? (int) $claims['exp'] : 0;
    }

    /**
     * Persist the given token when non-empty (e.g. the URL carries one)
     * and return the active token, falling back to the value already
     * stored when nothing new arrived.
     */
    public static function setToken(?string $token): ?string {
        if (!empty($token)) {
            Cookie::set(self::MF_TOKEN, $token);
            return $token;
        }
        return self::getToken();
    }

    public static function clearToken(): void {
        Cookie::unset(self::MF_TOKEN);
    }
}
