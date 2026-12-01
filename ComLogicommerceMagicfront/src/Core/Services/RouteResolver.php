<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Services;

use FWK\Enums\RouteType;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use SDK\Core\Enums\Resource;
use SDK\Dtos\Common\Route;
use SDK\Services\RouteService;

/**
 * Plugin-local route resolver.
 *
 * Subclasses SDK's RouteService only to reach its protected getParams()/getResourceElement()
 * with a custom path — the base class hardcodes the current request URL, which is not what
 * the widget handler needs when it resolves the page from HTTP_REFERER.
 *
 * @see RouteResolver::refererPagePId()
 */
class RouteResolver extends RouteService {

    /**
     * Resolves the LC Route DTO for an arbitrary storefront URL/path (e.g. a Referer) via
     * the same public route API the storefront uses for its own request.
     */
    public static function forPath(string $url): ?Route {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }
        $resolver = new self();
        $route = $resolver->getResourceElement(Route::class, Resource::ROUTE, $resolver->getParams($path));
        return $route instanceof Route ? $route : null;
    }

    /**
     * The pId of the MagicFront page the request was sent from, read from the Referer: the special page of its route,
     * or the id of a content page (PAGE); empty when unknown. Any other route's id is no page id.
     */
    public static function refererPagePId(): string {
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $route = $referer === '' ? null : self::forPath($referer);
        if (!$route instanceof Route) {
            return '';
        }
        $routeType = (string) $route->getType();
        return SpecialPagePId::forRouteType($routeType) ?? ($routeType === RouteType::PAGE ? (string) $route->getId() : '');
    }
}
