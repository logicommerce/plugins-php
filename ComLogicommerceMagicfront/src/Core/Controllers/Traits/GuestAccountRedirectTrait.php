<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Response;
use FWK\Core\Resources\RoutePaths;
use FWK\Enums\Parameters;
use FWK\Enums\RouteType;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Resources\GuestAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\VisitorSession;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes;
use SDK\Core\Dtos\Status;
use SDK\Dtos\Common\Route;

/**
 * The store's pages of a visitor who has not signed in — ask for the password link, set a new password from the e-mail
 * link, verify the e-mail — sent to their section of the MagicFront account page (E22 phase 8, #4509).
 *
 * Mixed into the plugin's subclasses of LogiCommerce's own controllers for those routes, and run from their
 * constructor: when the visitor has not signed in and the published account page has the section
 * ({@see GuestAccountUrl::section()}), it redirects there and ends the request; otherwise it does nothing and
 * LogiCommerce's controller serves the page, as before. The takeover gate lets these controllers run only then
 * ({@see PluginProperties::getControllerOverridePages()}); asked again here so the page never depends on the gate alone.
 *
 * The e-mail is verified HERE, once, as LogiCommerce's VerifyAccountController does on opening the link; the section only
 * reads how it went. The password link is passed on as `hash` and checked when the section paints
 * ({@see \Plugins\ComLogicommerceMagicfront\Core\PasswordReset\PasswordResetService}). Both codes are read as
 * LogiCommerce's controller reads them: its own request params, through its filter for each one.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits
 */
trait GuestAccountRedirectTrait {

    private function goToGuestAccountSection(Route $route): void {
        $section = GuestAccountUrl::section(
            AccountRedirectRoutes::GUEST[$route->getType()] ?? null,
            VisitorSession::signedIn(),
            PluginProperties::publishedAccountSections(),
            VisitorSession::loginRequired()
        );
        if ($section === null) {
            return;
        }
        $hash = $section === GuestAccountUrl::NEW_PASSWORD
            ? GuestAccountUrl::code($this->getRequestParam(Parameters::HASH, false, ''))
            : '';
        $verified = $section === GuestAccountUrl::VERIFY_ACCOUNT
            ? self::verifyEmail(GuestAccountUrl::code($this->getRequestParam(Parameters::UNIQUE_ID, false, '')))
            : null;
        Response::redirect(RoutePaths::getPath(RouteType::ACCOUNT) . '?' . GuestAccountUrl::panelQuery($section, $hash, $verified));
    }

    /** LogiCommerce's verification of the e-mail of the link. Without a code, not verified and LogiCommerce is not asked. */
    private static function verifyEmail(string $uniqueId): bool {
        if ($uniqueId === '') {
            return false;
        }
        $status = Loader::service(Services::USER)->verify($uniqueId);
        return $status instanceof Status && $status->getError() === null;
    }
}
