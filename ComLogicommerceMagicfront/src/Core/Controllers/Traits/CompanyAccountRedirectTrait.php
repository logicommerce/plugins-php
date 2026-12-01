<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits;

use FWK\Core\Resources\Response;
use FWK\Core\Resources\RoutePaths;
use FWK\Enums\RouteType;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes;
use SDK\Dtos\Common\Route;

/**
 * The store's company pages — employees, roles, company structure, switch account — sent to their section of the
 * MagicFront account page (E22 phase 9, #4510).
 *
 * Mixed into the plugin's subclasses of LogiCommerce's own controllers for those routes, and run from their
 * constructor: when the published account page has the section ({@see CompanyAccountUrl::section()}), it redirects
 * there and ends the request, with the division the store's address names as `id`; otherwise it does nothing and
 * LogiCommerce's controller serves the page, as before. The takeover gate lets these controllers run only then
 * ({@see PluginProperties::getControllerOverridePages()}); asked again here so the page never depends on the gate alone.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits
 */
trait CompanyAccountRedirectTrait {

    private function goToCompanyAccountSection(Route $route): void {
        $section = CompanyAccountUrl::section(
            AccountRedirectRoutes::COMPANY[$route->getType()] ?? null,
            PluginProperties::publishedAccountSections()
        );
        if ($section === null) {
            return;
        }
        Response::redirect(RoutePaths::getPath(RouteType::ACCOUNT) . '?' . CompanyAccountUrl::panelQuery($section, (string) $route->getId()));
    }
}
