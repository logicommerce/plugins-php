<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Dtos\Common;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Loader;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use FWK\Enums\RouteType;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\AccountPanelUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\GuestAccountUrl;
use FWK\Enums\RouteTypes\InternalAccount;
use FWK\Enums\RouteTypes\InternalCheckout;
use FWK\Enums\RouteTypes\InternalUser;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\CheckoutRoute;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\CheckoutScreen;
use Plugins\ComLogicommerceMagicfront\Core\Resources\OrderDetailUrl;
use Plugins\ComLogicommerceMagicfront\Core\Theme\MagicfrontTc;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RenderMode;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Core\Resources\VisitorSession;
use Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes;
use Plugins\ComLogicommerceMagicfront\Enums\AvailablePagesValue;
use Plugins\ComLogicommerceMagicfront\Enums\PluginPropertiesPropertyNames;
use Plugins\ComLogicommerceMagicfront\Dtos\Content\PageDocument;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use SDK\Core\Dtos\PluginProperties as CorePluginProperties;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Dtos\Traits\ElementTrait;
use SDK\Core\Registry;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Dtos\Catalog\Page\Page;
use SDK\Services\Parameters\Groups\PageParametersGroup;

/**
 * @package Plugins\ComLogicommerceMagicfront\Dtos\Common
 */
class PluginProperties extends CorePluginProperties {
    use ElementTrait;

    /**
     * Per-REQUEST memo of the special pages, keyed by pId: the page, or null when it is not published. Static, not
     * per object: the FWK builds more than one PluginProperties in a request, and each one would ask again.
     *
     * @var array
     */
    private static array $specialPages = [];

    /** Name of each special page in a batch call ({@see self::loadSpecialPages()}), followed by its pId. */
    private const SPECIAL_PAGE_BATCH_KEY = 'mffSpecialPage_';

    protected array $properties = [];

    public function getProperties(): array {
        return $this->properties;
    }

    protected function setProperties(array $properties): void {
        $this->properties = $this->setArrayField($properties, PluginPropertiesProperty::class);
    }

    /** Layout/chrome routes — broad: any chrome toggle on → all routes. */
    public function getAvailablePages(): array {
        if (RenderMode::isPreviewMode() || $this->isHeaderOverlayEnabled() || $this->isFooterOverlayEnabled()) {
            return $this->allRouteTypes();
        }
        return self::withCheckoutScreens($this->withAccountRedirects($this->routesFromAvailablepages()));
    }

    /** Controller takeover routes — strict: only BO `availablepages` (chrome toggles don't broaden). */
    public function getControllerOverridePages(): array {
        return self::withoutSectionPagesTheStoreServes(self::withoutAccessPagesTheStoreServes($this->routesTakenOver()));
    }

    /**
     * The takeover routes before the sign-in and create-account check ({@see self::withoutAccessPagesTheStoreServes()})
     * and the section check ({@see self::withoutSectionPagesTheStoreServes()}).
     */
    private function routesTakenOver(): array {
        if (RenderMode::isPreviewMode()) {
            return self::withoutOrderPagesTheStoreServes(self::withoutConditionalPagesTheStoreServes($this->allRouteTypes()));
        }
        return self::withCheckoutScreens(self::withoutOrderPagesTheStoreServes($this->withAccountRedirects(array_values(array_filter(
            $this->routesFromAvailablepages(),
            fn(string $routeType): bool => !$this->decidesThisRequest($routeType) || $this->specialPagePublished($routeType)
        )))));
    }

    /**
     * Returns the given routes with the current one when it is the confirm or denied order route, the checkout is taken
     * over and the published checkout page has that page painted.
     *
     * @param string[] $routes
     *
     * @return string[]
     */
    private static function withCheckoutScreens(array $routes): array {
        $current = self::currentRouteType();
        if (!in_array(RouteType::CHECKOUT, $routes, true) || !in_array($current, CheckoutScreen::getRoutes(), true)) {
            return $routes;
        }
        if (CheckoutScreen::isPainted(self::loadPageDocument(SpecialPagePId::CHECKOUT), CheckoutScreen::getRouteScreenKey($current))) {
            $routes[] = $current;
        }
        return $routes;
    }

    /**
     * The address of one order stays LogiCommerce's when LogiCommerce itself asks for it: its «view order» popup (AJAX)
     * and a guest's order (`?token=`). Taken over, both were redirected to the account page: the popup filled with the
     * whole page and the guest landed on the login (#4508, {@see OrderDetailUrl::keepsStorePage()}).
     *
     * @param string[] $routes
     * @return string[]
     */
    private static function withoutOrderPagesTheStoreServes(array $routes): array {
        // Built only when the address has a token: the FWK's filter needs the FWK, which the plugins CI does not have.
        $guestToken = RequestQuery::has(OrderDetailUrl::GUEST_TOKEN)
            ? RequestQuery::value(OrderDetailUrl::GUEST_TOKEN, FilterInputFactory::getTokenParameter()[Parameters::TOKEN])
            : null;
        if (!OrderDetailUrl::keepsStorePage($guestToken)) {
            return $routes;
        }
        return array_values(array_diff($routes, AccountRedirectRoutes::ORDER));
    }

    /**
     * The pages that go to the account page only on their own conditions (a visitor's who has not signed in, and the
     * company pages) stay LogiCommerce's unless they go there in this request ({@see self::conditionalRoutesTakenOver()}),
     * also in the editor's preview, which takes over every other route.
     *
     * @param string[] $routes
     * @return string[]
     */
    private static function withoutConditionalPagesTheStoreServes(array $routes): array {
        $storeServes = array_diff(AccountRedirectRoutes::conditionalTypes(), self::conditionalRoutesTakenOver());
        return array_values(array_diff($routes, $storeServes));
    }

    /**
     * Theme configuration takeover routes, read by FWK PluginOverrideTrait::getActiveTcModifiers() for
     * {@see \Plugins\ComLogicommerceMagicfront\Core\Theme\TcModifier}: the submits of the forms MagicFront
     * renders on the pages the merchant enabled in BO, and the checkout routes FWK steers by the one step
     * checkout setting. Kept apart from the layout and controller lists so these internal routes never get the
     * chrome/Twig initializer. TcModifier itself decides on each submit: a form submit takes the MagicFront Tc only
     * when a MagicFront widget sent it and its page is served ({@see self::isServed()}), and the one step checkout
     * only applies while mff_CHECKOUT is published. Plus the submits of every form LogiCommerce protects with its
     * captcha, where the MagicFront widget that sent the form decides it ({@see MagicfrontTc::getCaptchaRoutes()}):
     * those forms can sit on any page, so always; and so the submit of a form that can sit on any page, whose fields
     * are the widget's ({@see MagicfrontTc::getPostedFormRoutes()}).
     *
     * @return string[]
     */
    public function getTcOverridePages(): array {
        $routes = $this->routesFromAvailablepages();
        return array_values(array_unique(array_merge(
            in_array(RouteType::CHECKOUT, $routes, true) ? [InternalCheckout::ADD_CUSTOMER, InternalCheckout::OSC_RECALCULATE, InternalCheckout::NEXT_STEP, InternalUser::ADD_USER, InternalUser::SET_ADDRESS_BOOK, ...CheckoutRoute::oneStepRoutes()] : [],
            in_array(RouteType::ACCOUNT, $routes, true) ? [InternalUser::ADD_USER, InternalUser::SET_ADDRESS_BOOK, InternalAccount::UPDATE_ACCOUNT, InternalAccount::UPDATE_REGISTERED_USER] : [],
            MagicfrontTc::getCaptchaRoutes(),
            MagicfrontTc::getPostedFormRoutes()
        )));
    }

    /**
     * When ACCOUNT is being taken over (present in $routes — i.e. enabled and, for the strict gate,
     * published), the native account/user sub-routes are folded into /accounts/used, so append them
     * (see {@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\AccountRedirectController}), and so is the
     * page that goes to the account page on its own conditions when it goes there ({@see self::conditionalRoutesTakenOver()}).
     * If the merchant disables account, ACCOUNT is absent and nothing is appended.
     *
     * @param string[] $routes
     * @return string[]
     */
    private function withAccountRedirects(array $routes): array {
        if (in_array(RouteType::ACCOUNT, $routes, true)) {
            $routes = array_merge($routes, AccountRedirectRoutes::types(), self::conditionalRoutesTakenOver());
        }
        return array_values(array_unique($routes));
    }

    /**
     * The page of a visitor who has not signed in (lost password, new password, verify the e-mail) that goes to the
     * account page in THIS request (E22 phase 8, #4509): only the route being served, only without a session and only
     * when the published account page has its section ({@see GuestAccountUrl::section()}). Otherwise none, and
     * LogiCommerce keeps serving its own page, as before. Asked only on one of those routes; the page is the one the
     * account check already brought in this request.
     *
     * @return string[]
     */
    private static function guestRoutesTakenOver(): array {
        $current = self::currentRouteType();
        $section = AccountRedirectRoutes::GUEST[$current] ?? null;
        if ($section === null) {
            return [];
        }
        return GuestAccountUrl::section($section, VisitorSession::signedIn(), self::publishedAccountSections(), VisitorSession::loginRequired()) === null ? [] : [$current];
    }

    /**
     * The company page (employees, roles, structure, switch account) that goes to the account page in THIS request
     * (E22 phase 9, #4510): only the route being served and only when the published account page has its section
     * ({@see CompanyAccountUrl::section()}). Otherwise none, and LogiCommerce keeps serving its own page, as before.
     *
     * @return string[]
     */
    private static function companyRoutesTakenOver(): array {
        $current = self::currentRouteType();
        $section = AccountRedirectRoutes::COMPANY[$current] ?? null;
        if ($section === null) {
            return [];
        }
        return CompanyAccountUrl::section($section, self::publishedAccountSections()) === null ? [] : [$current];
    }

    /**
     * The page that goes to the account page on its own conditions in THIS request: a visitor's who has not signed in
     * ({@see self::guestRoutesTakenOver()}) or a company page ({@see self::companyRoutesTakenOver()}). At most one: the
     * route being served.
     *
     * @return string[]
     */
    private static function conditionalRoutesTakenOver(): array {
        return array_merge(self::guestRoutesTakenOver(), self::companyRoutesTakenOver());
    }

    /**
     * The sections of the published account page (`content.accountSections`, #4504), or null when it is not published
     * or does not say (published before the list existed, or not readable).
     *
     * @return string[]|null
     */
    public static function publishedAccountSections(): ?array {
        return self::loadPageDocument(SpecialPagePId::ACCOUNT)?->accountSections();
    }

    /** The route type being served, or '' when it is not known yet. */
    private static function currentRouteType(): string {
        try {
            return Registry::exist(Registry::PAGE_TYPE) ? (string) Registry::get(Registry::PAGE_TYPE) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Whether `$routeType` decides anything in THIS request. The FWK only asks whether the CURRENT route is in
     * {@see getControllerOverridePages()}, yet every type the merchant enabled used to be checked against the API on
     * every page view — one call per type, each bringing the whole page: 3-5 s per page on nightly. A type that
     * decides nothing here is listed by the merchant's setting alone. What decides: the current route, and the
     * account page when the current route is one of the account sub-routes folded into it, or one of the pages that
     * may go to it on their own conditions (a visitor's who has not signed in, a company page). When the current route is not known yet, every type decides,
     * as before.
     */
    private function decidesThisRequest(string $routeType): bool {
        $current = self::currentRouteType();
        if ($current === '' || $current === $routeType) {
            return true;
        }
        return $routeType === RouteType::ACCOUNT && (in_array($current, AccountRedirectRoutes::types(), true)
            || in_array($current, AccountRedirectRoutes::conditionalTypes(), true));
    }

    /**
     * Returns whether MagicFront serves the page of the given route: enabled in BO and published
     *
     * @param string $routeType
     *
     * @return bool
     */
    public function isServed(string $routeType): bool {
        return in_array($routeType, $this->routesFromAvailablepages(), true) && $this->specialPagePublished($routeType);
    }

    /**
     * A route with a singleton special page ({@see SpecialPagePId::forRouteType}) may take over ONLY
     * when that page exists; until it is published producción keeps serving the commerce's own
     * controller. Routes without one (e.g. PAGE / pageModules) are never gated — they carry their
     * own per-page blob and are handled downstream.
     */
    private function specialPagePublished(string $routeType): bool {
        $pId = SpecialPagePId::forRouteType($routeType);
        return $pId === null ? true : $this->pageExists($pId);
    }

    /**
     * Whether a MagicFront page with the given stable pId exists (is published). Per-request memoized,
     * shared by controller takeover AND chrome/panel injection so an unpublished special page keeps
     * producción on the commerce's own rendering. Public so {@see \Plugins\ComLogicommerceMagicfront\Core\Twig\TwigInitializer}
     * gates mff_HEADER / mff_FOOTER and the legacy mff_CHROME / mff_PANELS through the same memo, filled for the four
     * in one batch call ({@see self::loadSpecialPages()}). Always asked in THIS request, never
     * remembered from an earlier one: a page unpublished a second ago is already gone here, so a route never takes
     * over to paint a page that is not there.
     */
    public function pageExists(string $pId): bool {
        return self::loadSpecialPage($pId) !== null;
    }

    /**
     * Returns the MagicFront properties of this store, null when they cannot be read (the theme then decides)
     *
     * @return PluginProperties|NULL
     */
    public static function current(): ?self {
        try {
            $properties = Loader::service(Services::PLUGIN)->getRoutePluginProperties(ComLogicommerceMagicfrontController::PLUGIN_MODULE);
        } catch (\Throwable) {
            return null;
        }
        return $properties instanceof self ? $properties : null;
    }

    /**
     * The published page with this pId, or with this id when it is a number (a content page): a pId goes through
     * {@see self::loadSpecialPage()}.
     */
    public static function loadPage(string $pId): ?Page {
        return ctype_digit($pId) ? Loader::service(Services::PAGE)->getPage((int) $pId) : self::loadSpecialPage($pId);
    }

    /** The published MagicFront content of the page with this pId or id ({@see self::loadPage()}), or null. */
    public static function loadPageDocument(string $pId): ?PageDocument {
        return PageDocument::fromJson(self::loadPage($pId)?->getLanguage()?->getPageContent());
    }

    /**
     * The published special page with this pId, fetched once per request: whoever asks first (the existence check,
     * the route painting it, the chrome) brings it, and the others reuse it. Each one used to be fetched twice per
     * page view. A failed call counts as not published for this request, as before.
     */
    public static function loadSpecialPage(string $pId): ?Page {
        if (!array_key_exists($pId, self::$specialPages)) {
            $page = null;
            try {
                $page = self::firstPage(Loader::service(Services::PAGE)->getPages(self::specialPageParams($pId)));
            } catch (\Throwable) {
                $page = null;
            }
            self::$specialPages[$pId] = $page;
        }
        return self::$specialPages[$pId];
    }

    /**
     * The store's sign-in and create-account pages stay LogiCommerce's for a visitor who has not signed in when the
     * published account page cannot paint that form (#9892, {@see GuestAccountUrl::accessTakenOver()}): sent there, the
     * visitor landed on the account menu with no way to sign in or to create an account. Asked only on one of those
     * routes and only when it is being taken over; the page is the one the account check already brought.
     *
     * @param string[] $routes
     * @return string[]
     */
    private static function withoutAccessPagesTheStoreServes(array $routes): array {
        $current = self::currentRouteType();
        $section = AccountRedirectRoutes::ACCESS[$current] ?? null;
        if ($section === null || !in_array($current, $routes, true)) {
            return $routes;
        }
        $page = self::publishedAccountPage();
        if (GuestAccountUrl::accessTakenOver(
            $section,
            VisitorSession::signedIn(),
            VisitorSession::loginRequired(),
            $page?->accountSections(),
            $page?->widgetFamilies() ?? [],
            $page?->signedInEmpty() ?? false
        )) {
            return $routes;
        }
        return array_values(array_diff($routes, [$current]));
    }

    /**
     * A store's account address (addresses, orders, change the password…) stays LogiCommerce's when the published account
     * page has no section for it (D7-a, {@see AccountPanelUrl::takenOver()}): sent there, the account menu opened its first
     * section instead. Not the sign-in and create-account pages, which have their own rule
     * ({@see self::withoutAccessPagesTheStoreServes()}), and an order's address lands on its detail or on the orders list.
     * Asked only on one of those routes and only when it is being taken over, also in the editor's preview, as the company
     * and visitor pages; the page is the one the account check already brought.
     *
     * @param string[] $routes
     * @return string[]
     */
    private static function withoutSectionPagesTheStoreServes(array $routes): array {
        $current = self::currentRouteType();
        $section = AccountRedirectRoutes::PANEL[$current] ?? null;
        if ($section === null || isset(AccountRedirectRoutes::ACCESS[$current]) || !in_array($current, $routes, true)) {
            return $routes;
        }
        $sections = in_array($current, AccountRedirectRoutes::ORDER, true) ? [OrderDetailUrl::SECTION, $section] : [$section];
        $page = self::publishedAccountPage();
        // An empty «Con sesión» only counts for a shopper who has signed in: «Sin sesión» is the page's whatever it holds.
        $nothingForTheShopper = VisitorSession::signedIn() && ($page?->signedInEmpty() ?? false);
        if (AccountPanelUrl::takenOver($sections, $page?->accountSections(), $page?->widgetFamilies() ?? [], $nothingForTheShopper)) {
            return $routes;
        }
        return array_values(array_diff($routes, [$current]));
    }

    /** The published account page's content, or null when it is not published or not a MagicFront page. */
    private static function publishedAccountPage(): ?PageDocument {
        $page = self::loadSpecialPage(SpecialPagePId::ACCOUNT);
        return PageDocument::fromJson($page?->getLanguage()?->getPageContent());
    }

    /**
     * Brings into the same per-request memo, in ONE batch call, those of `$pIds` this request has not asked for yet:
     * the chrome pages (the header, the footer and their legacy pages) are read together, so a store keeps one call
     * however many of them it has. Nothing is asked when every one is already known. A failed call, or a failed
     * answer, counts as not published for this request, as in {@see self::loadSpecialPage()}.
     *
     * @param string[] $pIds
     */
    public static function loadSpecialPages(array $pIds): void {
        $missing = array_values(array_unique(array_filter(
            $pIds,
            static fn(string $pId): bool => !array_key_exists($pId, self::$specialPages)
        )));
        if ($missing === []) {
            return;
        }
        try {
            $requests = new BatchRequests();
            foreach ($missing as $pId) {
                Loader::service(Services::PAGE)->addGetPages($requests, self::SPECIAL_PAGE_BATCH_KEY . $pId, self::specialPageParams($pId));
            }
            $answers = BatchService::getInstance()->send($requests);
        } catch (\Throwable) {
            $answers = [];
        }
        foreach ($missing as $pId) {
            self::$specialPages[$pId] = self::firstPage($answers[self::SPECIAL_PAGE_BATCH_KEY . $pId] ?? null);
        }
    }

    private static function specialPageParams(string $pId): PageParametersGroup {
        $params = new PageParametersGroup();
        $params->setPId($pId);
        return $params;
    }

    /** The page an answer of the page service brings, or null when it brings none (not published, or an error). */
    private static function firstPage(mixed $collection): ?Page {
        $first = $collection instanceof ElementCollection ? ($collection->getItems()[0] ?? null) : null;
        return $first instanceof Page ? $first : null;
    }

    /** @return string[] */
    private function routesFromAvailablepages(): array {
        return array_values(array_filter(array_map(
            static fn($v) => AvailablePagesValue::TO_ROUTE_TYPE[$v] ?? null,
            $this->getAvailablepagesValues()
        )));
    }

    /** @return string[] */
    private function allRouteTypes(): array {
        return array_values(array_filter(
            (new \ReflectionClass(\FWK\Enums\RouteType::class))->getConstants(),
            'is_string'
        ));
    }

    public function isHeaderOverlayEnabled(): bool {
        return $this->getBooleanProperty(PluginPropertiesPropertyNames::USEHEADER);
    }

    public function isFooterOverlayEnabled(): bool {
        return $this->getBooleanProperty(PluginPropertiesPropertyNames::USEFOOTER);
    }

    /** @return string[] */
    private function getAvailablepagesValues(): array {
        foreach ($this->properties as $property) {
            if ($property->getName() === PluginPropertiesPropertyNames::AVAILABLEPAGES) {
                return $property->getValue() ?? [];
            }
        }
        return [];
    }

    private function getBooleanProperty(string $name): bool {
        foreach ($this->properties as $property) {
            if ($property->getName() === $name) {
                return filter_var($property->getValue(), FILTER_VALIDATE_BOOLEAN);
            }
        }
        return false;
    }
}
