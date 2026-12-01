<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use FWK\Core\Resources\LcFWK;
use FWK\Core\Resources\Utils;

/**
 * Whether the visitor has signed in, for the pages that only a visitor who has not goes to the account page with
 * (E22 phase 8, #4509): the takeover gate and the redirect ask the same question here. When it cannot be told, signed
 * in: the store keeps its own page, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class VisitorSession {

    public static function signedIn(): bool {
        try {
            return Utils::isSessionLoggedIn();
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Whether the store requires signing in to browse: LogiCommerce's `loginRequired`, from the store's settings in its
     * management (the FWK's own module properties), never from the theme. Then a visitor without a session only reaches
     * LogiCommerce's sign-in, register and password pages (#6622). When it cannot be told, required: the store keeps its
     * own pages, as before.
     */
    public static function loginRequired(): bool {
        try {
            return LcFWK::getLoginRequired();
        } catch (\Throwable) {
            return true;
        }
    }
}
