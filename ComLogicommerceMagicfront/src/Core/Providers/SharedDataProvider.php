<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Providers;

use FWK\Core\Resources\DateTimeFormatter;
use FWK\Core\Resources\Language;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\RoutePaths;
use FWK\Core\Resources\Session;
use FWK\Core\Resources\Utils;
use FWK\Enums\Services;
use FWK\Services\LmsService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BasketWidgetData;
use Plugins\ComLogicommerceMagicfront\Services\WidgetsService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\MagicfrontUtils;
use Plugins\ComLogicommerceMagicfront\Core\Resources\SampleCategories;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RenderMode;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WeekStart;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\MagicfrontProductFunctions;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Security\WidgetSecurityPolicy;
use SDK\Application;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Basket\Basket;
use SDK\Enums\PostalCodeType;
use SDK\Services\Parameters\Groups\Geolocation\LocationParametersGroup;

/**
 * Provides the platform-neutral `shared.*` container consumed by ANY widget (not just account) — the
 * FWK `session`/`settings` globals mirrored whole (`shared.session`, `shared.settings`) plus derived
 * env data (`countries`, `countryNames`, `locationData`, `companyRoles`, `companyLicenses`, `customTags`); base `licenses`
 * come from {@see \Plugins\ComLogicommerceMagicfront\Dtos\Common\BaseShared}. A widget reads uniform `shared.*` keys regardless of
 * platform — porting = re-fill these in the plugin, widget JSON untouched.
 *
 * `shared.*` is UNIVERSAL — {@see self::appliesTo()} always returns true, so it is built on every
 * render and reaches EVERY widget (not just account/location widgets; e.g. an `image` widget can read
 * `shared.session`/`shared.settings`/`shared.licenses`). What a widget reads from the store's API is
 * `page.service.*` ({@see ServiceDataProvider}).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Providers
 */
class SharedDataProvider implements WidgetDataProvider {

    /** @var array<string,string>|null */
    private ?array $countryNameMap = null;

    /** @var array|null */
    private ?array $countrySettingsItems = null;

    /**
     * No widget-type list: `shared.*` reaches every widget.
     *
     * @return string[]
     */
    public function handledTypes(): array {
        return [];
    }

    /** Always applies: `shared.*` is universal env data for ANY widget, built on every render. */
    public function appliesTo(ProviderContext $ctx): bool {
        return true;
    }

    public function addBatch(BatchRequests $requests, ProviderContext $ctx): void {
    }

    /** Nothing to attach: `shared` is built in {@see self::sharedData()}. */
    public function attach(?ElementCollection $pages, ProviderContext $ctx): void {
    }

    /**
     * @return array `shared.*` extras (session/settings/countries/countryNames/locationData/basket/companyRoles/
     *         companyLicenses/customTags/paths/calendar).
     *         The countries, the locations and the basket only when a template of the render reads them ({@see SharedNeeds}, #4251):
     *         they cost API calls (or writing out every row) on every page and only the blocks that ask for them use them.
     */
    public function sharedData(ProviderContext $ctx): array {
        return [
            'session'      => $this->buildSessionShared(),
            'taxesIncluded' => self::taxesIncluded(),
            'settings'     => $this->buildSettingsShared(),
            'companyRoles' => $this->serialize($ctx->getData('companyRoles')),
            'companyLicenses' => self::companyLicenses(),
            'customTags'   => $this->serialize($ctx->getData('customTags')),
            'paths'        => $this->buildPaths(),
            'calendar'     => self::buildCalendar(),
        ] + $this->onDemandShared(array_filter(SharedNeeds::ON_DEMAND, [$ctx, 'needsShared']));
    }

    /**
     * The costly `shared.*` keys asked for ({@see SharedNeeds::ON_DEMAND}); any other key is ignored. Also what the
     * header, footer and panels get on top of the page's container when one of their blocks reads a key the page
     * did not need.
     *
     * @param string[] $keys
     * @return array
     */
    public function onDemandShared(array $keys): array {
        $shared = [];
        foreach (array_intersect(SharedNeeds::ON_DEMAND, $keys) as $key) {
            $shared[$key] = match ($key) {
                'countries'    => $this->buildCountries(),
                'countryNames' => $this->buildCountryNames(),
                'locationData' => $this->buildLocationData(),
                'basket'           => self::sessionBasketShared(),
                'categoryDropdown' => self::categoryDropdownShared(),
            };
        }
        return $shared;
    }

    /** Memo of the sample basket for this request: one call however many pieces paint. */
    private static ?array $sampleBasket = null;

    /** MagicFront's sample basket in the language being edited, or null when the backend does not answer one. */
    private static function sampleBasket(): ?array {
        if (self::$sampleBasket !== null) {
            return self::$sampleBasket;
        }
        try {
            $language = MagicfrontUtils::contentLanguage(Language::getInstance()->getLanguage());
            $sample = WidgetsService::getInstance()->getSample('basket', $language);
        } catch (\Throwable) {
            return null;
        }
        if (!is_array($sample) || !isset($sample['items']) || !is_array($sample['items'])) {
            return null;
        }
        $sample['mffSample'] = true;
        return self::$sampleBasket = $sample;
    }

    /** Memo of the sample category of the header's dropdown for this request: one call however many pieces paint. */
    private static ?array $sampleCategoryDropdown = null;

    /**
     * `shared.categoryDropdown`: in the canvas, MagicFront's sample category (`GET /samples/category-dropdown`, the
     * furniture of the sample store, in the language being edited), with the shape of an entry of mff_getCategories():
     * the dropdown's pieces paint it FIRST, ahead of the store's own categories, so the merchant designs the dropdown on
     * a full branch (picture, description, two levels) whatever the catalogue has, and hovering the real bar still opens
     * the real category (02-11-2026). Outside the canvas, or when the backend does not answer, empty: nothing changes.
     */
    private static function categoryDropdownShared(): array {
        if (!RenderMode::isCanvasMode()) {
            return [];
        }
        // The canvas bar already starts with this branch ({@see SampleCategories}): handing it again would paint it twice.
        if (SampleCategories::forEditor(Language::getInstance()->getLanguage()) !== []) {
            return [];
        }
        if (self::$sampleCategoryDropdown !== null) {
            return self::$sampleCategoryDropdown;
        }
        try {
            $language = MagicfrontUtils::contentLanguage(Language::getInstance()->getLanguage());
            $sample = WidgetsService::getInstance()->getSample('category-dropdown', $language);
        } catch (\Throwable) {
            return [];
        }
        if (!is_array($sample) || !isset($sample['id'], $sample['subcategories']) || !is_array($sample['subcategories'])) {
            return [];
        }
        unset($sample['$comment']);
        return self::$sampleCategoryDropdown = $sample;
    }

    /**
     * `shared.basket`: the shopper's basket as basketContent reads `page.basket` ({@see BasketWidgetData}: the SDK basket
     * untouched, plus each option's text and the warnings with LogiCommerce's own words), and in a field of its own,
     * `mffTaxesIncluded`, whether the store shows its prices with taxes, read as LogiCommerce reads it
     * ({@see MagicfrontProductFunctions::taxesIncluded()}): the amounts the pieces paint follow it. The pieces of the
     * basket panel read it: they paint in the header of every page, where no controller attaches `page.basket`, and they
     * are repainted alone through `widgetContent` after every change of the basket. Without a basket, only the tax flag.
     */
    public static function basketShared(?Basket $basket, bool $taxesIncluded, ?BasketWidgetData $data = null): array {
        $shared = $basket === null ? [] : ($data ?? new BasketWidgetData())->of($basket);
        $shared['mffTaxesIncluded'] = $taxesIncluded;
        return $shared;
    }

    /**
     * The session's basket for {@see basketShared()}. A session that has none yet (its typed property unset) or a basket
     * that cannot be written out leaves it without rows instead of taking the whole page render down: the pieces then
     * paint an empty basket, as the theme's own mini basket would.
     */
    private static function sessionBasketShared(): array {
        // In the canvas the basket pieces paint MagicFront's sample basket (`GET /samples/basket`, the furniture of the
        // sample store, in the language being edited), as a product page paints the sample product: not the editor's
        // own session basket, and not a demo written inside each template (02-11-2026). Marked `mffSample`.
        if (RenderMode::isCanvasMode()) {
            $sample = self::sampleBasket();
            if ($sample !== null) {
                return $sample;
            }
        }
        $taxesIncluded = MagicfrontProductFunctions::taxesIncluded();
        try {
            return self::basketShared(Session::getInstance()->getBasket(), $taxesIncluded);
        } catch (\Throwable) {
            return self::basketShared(null, $taxesIncluded);
        }
    }

    /**
     * `shared.calendar`: the commerce's calendar as the widgets' date pickers read it — `firstDayOfWeek` (0 = Sunday …
     * 6 = Saturday, {@see WeekStart}). Empty when LogiCommerce has no calendar: a widget then keeps its own default
     * (#5064: the account's birthday pickers stay on Monday, as before).
     */
    private static function buildCalendar(): array {
        $calendar = ['datePattern' => Utils::getJSDatePatternByLocale(Session::getInstance()->getGeneralSettings()->getLocale())];
        $firstDayOfWeek = WeekStart::fromCalendar(DateTimeFormatter::getCalendar());
        return $firstDayOfWeek === null ? $calendar : $calendar + ['firstDayOfWeek' => $firstDayOfWeek];
    }

    /**
     * Synthetic `shared.paths` key for the plugin's own AJAX route. It is not a FWK RouteType, so it is
     * not in {@see RoutePaths::getRouteTypePaths()}; publishing it here lets a widget build the endpoint
     * from `shared.paths` like every other action URL instead of hardcoding `/lc_ecom_internal/...`,
     * which breaks on any commerce whose INTERNAL_PREFIX or internal URL prefix differs.
     */
    public const PLUGIN_ROUTE_KEY = 'MFF_PLUGIN_ROUTE';

    /** @return array<string, string> */
    private function buildPaths(): array {
        if (!class_exists(RoutePaths::class)) {
            return [];
        }
        $paths = [];
        foreach (array_keys(RoutePaths::getRouteTypePaths()) as $routeType) {
            try {
                $paths[$routeType] = RoutePaths::getPath($routeType);
            } catch (\Throwable) {
                continue;
            }
        }
        $paths[self::PLUGIN_ROUTE_KEY] = '/' . INTERNAL_PREFIX . '/resources/plugin_route/' . ComLogicommerceMagicfrontController::PLUGIN_MODULE;
        return $paths;
    }

    /**
     * `shared.taxesIncluded` (#4347): whether the store shows its prices with taxes included. The one place a widget
     * reads it, instead of `themeConfiguration.commerce.showTaxesIncluded`, and the same mode mff_product_prices
     * charges with: LogiCommerce's catalog setting, never the theme (#6963, MagicfrontProductFunctions::taxesIncluded).
     */
    private static function taxesIncluded(): bool {
        return MagicfrontProductFunctions::taxesIncluded();
    }

    /**
     * Session getters excluded from the `shared.session` mirror: they trigger API calls / are heavy /
     * are sensitive / are not session DATA (framework objects). Everything else is carried verbatim.
     */
    private const SESSION_SKIP = [
        'getInstance',
        'getValue',
        'getValues',
        'getOrders',
        'getOrder',
        'getBasketGridProducts',
        'getExpressCheckoutPlugins',
        'getBasketToken',
        'getDefaultTheme',
        'getDefaultRoute',
        'getNavigationHash',
        'getWarnings',
    ];

    /**
     * `shared.session` mirrors the WHOLE FWK `session` global: every public no-arg `get*` (minus
     * {@see self::SESSION_SKIP}) becomes a key (getBasket→`basket`, getGeneralSettings→`generalSettings`,
     * …), carried verbatim. So a widget reads `shared.session.<anything session exposes>` (e.g.
     * `shared.session.basket.account`, `shared.session.generalSettings.country`) and NEW session fields
     * flow through with no plugin change. Works on full-page AND per-widget AJAX render (uses the
     * session singleton, not the ProviderContext which has no session there).
     *
     * @return array
     */
    private function buildSessionShared(): array {
        return $this->mirrorObject(Session::getInstance(), self::SESSION_SKIP);
    }

    /**
     * `shared.settings` mirrors the WHOLE `EcommerceSettings` — every setting carried verbatim, so a
     * widget reads `shared.settings.<anything>` (e.g. `accountRegisteredUsersSettings.cardinalityPlus`)
     * and NEW settings flow through with no plugin change.
     *
     * @return array
     */
    private function buildSettingsShared(): array {
        $settings = Application::getInstance()->getEcommerceSettings();
        return $settings !== null ? $this->mirrorObject($settings) : [];
    }

    /**
     * Getters the mirror never calls, at ANY depth, because calling them writes on the platform. FWK
     * `SessionShoppingList::getDefaultOneId()` CREATES the account's default shopping list when the session
     * holds no id: mirroring `shared.session` fired that POST on every page view (403 for a visitor, a new
     * «Favoritos» list for a customer without one). The default list still travels in
     * `shared.session.shoppingList.shoppingLists`, each list with its `defaultOne` flag.
     */
    private const WRITING_GETTERS = ['getDefaultOneId'];

    /** Recursion depth for mirroring nested plain (non-JsonSerializable) objects — bounds Route/Theme trees. */
    private const MIRROR_DEPTH = 3;

    /**
     * Mirror an object's public no-arg `get*` methods into an array (getBasket→`basket`), each carried
     * verbatim (per the data-carrier rule — NEVER hand-pick fields). $skip excludes getter names that
     * trigger API calls / are heavy / sensitive / are not data. Values that are JsonSerializable (SDK
     * `Element` DTOs like Basket/Account) serialize via `json_encode`; plain framework objects (private
     * props, no `jsonSerialize` → would encode to `{}`, e.g. `SessionGeneralSettings`) are recursively
     * mirrored so their getters survive too.
     *
     * @param string[] $skip
     * @return array
     */
    private function mirrorObject(object $obj, array $skip = []): array {
        return self::pruneSecrets(json_decode(json_encode($this->mirrorGetters($obj, $skip, self::MIRROR_DEPTH)), true) ?? []);
    }

    /**
     * Drops every key that names a secret, at any depth, with the widget sandbox's own pattern
     * ({@see WidgetSecurityPolicy::DENIED_MEMBER_PATTERN}). The sandbox never checks arrays, and `shared.settings` /
     * `shared.session` mirror whole store objects verbatim: without this a widget template could print a setting
     * such as a payment plugin's key.
     */
    private static function pruneSecrets(array $data): array {
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(WidgetSecurityPolicy::DENIED_MEMBER_PATTERN, $key)) {
                unset($data[$key]);
            } elseif (is_array($value)) {
                $data[$key] = self::pruneSecrets($value);
            }
        }
        return $data;
    }

    /**
     * @param string[] $skip
     * @return array
     */
    private function mirrorGetters(object $obj, array $skip, int $depth): array {
        $out = [];
        foreach ((new \ReflectionObject($obj))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $name = $method->getName();
            if ($method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
                continue;
            }
            if (strncmp($name, 'get', 3) !== 0 || in_array($name, $skip, true) || in_array($name, self::WRITING_GETTERS, true)) {
                continue;
            }
            try {
                $out[lcfirst(substr($name, 3))] = $this->mirrorValue($method->invoke($obj), $depth);
            } catch (\Throwable $e) {
            }
        }
        return $out;
    }

    /** A JsonSerializable object / scalar / array is kept as-is; a plain object is recursively mirrored. */
    private function mirrorValue(mixed $value, int $depth): mixed {
        if (is_object($value) && !($value instanceof \JsonSerializable)) {
            return $depth > 0 ? $this->mirrorGetters($value, [], $depth - 1) : null;
        }
        return $value;
    }

    /**
     * `shared.companyLicenses` (#8998, request 451 · 4): the company account licences as LogiCommerce derives them, so
     * no template repeats its rules over the raw `shared.licenses`. `rolesManagement`: roles, structure and moving an
     * employee (`LmsService::hasAdvcaRolesManagement()`, ADVCAB or ADVCA); `orderApproval`: the order approval workflow
     * (`LmsService::getAdvcaLicense()`). Whether the user is a main user is already in
     * `shared.session.basket.accountRegisteredUser.master`.
     *
     * @return array{rolesManagement: bool, orderApproval: bool}
     */
    private static function companyLicenses(): array {
        return [
            'rolesManagement' => LmsService::hasAdvcaRolesManagement(),
            'orderApproval'   => LmsService::getAdvcaLicense(),
        ];
    }

    /** @return array serialize an ElementCollection (or [] when absent) */
    private function serialize(mixed $collection): array {
        if (!$collection instanceof ElementCollection) {
            return [];
        }
        $serialized = json_decode(json_encode($collection->getItems()), true);
        return is_array($serialized) ? $serialized : [];
    }

    /**
     * Country code → localized name, resolved ONCE per request. `Utils::getCountryNameByCountryCode`
     * memoizes a single code per call and re-fetches the WHOLE geolocation countries list on every
     * miss (one HTTPS round-trip per country when the Redis object cache is off), so building the
     * map from one `Utils::getCountries()` call replaces N remote calls with one.
     *
     * @return array<string,string>
     */
    private function countryNameMap(): array {
        if ($this->countryNameMap === null) {
            $map = [];
            foreach (Utils::getCountries()->getItems() as $country) {
                $map[$country->getCode()] = $country->getName();
            }
            $this->countryNameMap = $map;
        }
        return $this->countryNameMap;
    }

    /** @return array Commerce country settings items, fetched once per request. */
    private function countrySettingsItems(): array {
        if ($this->countrySettingsItems === null) {
            $countrySettings = Application::getInstance()->getCountriesSettings(Language::getInstance()->getLanguage());
            $this->countrySettingsItems = $countrySettings?->getItems() ?? [];
        }
        return $this->countrySettingsItems;
    }

    /** @return array */
    private function buildCountries(): array {
        $countries = [];
        $names = $this->countryNameMap();
        foreach ($this->countrySettingsItems() as $country) {
            $countries[] = [
                'code' => $country->getCode(),
                'name' => $names[$country->getCode()] ?? '',
                'raw'  => json_decode(json_encode($country), true),
            ];
        }
        return $countries;
    }

    /** @return array country code → localized name */
    private function buildCountryNames(): array {
        $names = [];
        $map = $this->countryNameMap();
        foreach ($this->countrySettingsItems() as $country) {
            $names[$country->getCode()] = $map[$country->getCode()] ?? '';
        }
        return $names;
    }

    /**
     * @return array
     */
    private function buildLocationData(): array {
        $defaultCountry = self::startCountry($this->countrySettingsItems(), [
            Session::getInstance()->getGeneralSettings()->getCountry(),
            Application::getInstance()->getEcommerceSettings()?->getGeneralSettings()?->getDefaultCountry() ?? '',
        ]);
        $provinces = [];
        foreach ($defaultCountry === null ? [] : $this->countryLocations($defaultCountry->getCode()) as $location) {
            $provinces[] = [
                'locationId' => $location->getLocationId(),
                'value'      => $location->getValue(),
                'raw'        => json_decode(json_encode($location), true),
            ];
        }
        return [
            'defaultCountryCode'  => $defaultCountry?->getCode(),
            'postalCodeInCountry' => $defaultCountry?->getPostalCodeType() === PostalCodeType::STATE_CITY_POSTAL_CODE,
            'provinces'           => $provinces,
            'locationMode'        => $this->locationMode(),
        ];
    }

    /**
     * The country an address form starts on: the first of $wanted the store sells to, else the first of the list. The
     * FWK's own forms go from the shopper's country (the session's) straight to the first of the list
     * ({@see \FWK\Core\Controllers\Traits\AddDefaultCountryAndLocationsTrait::getDefaultCountry()}); with the store's
     * own default country in between, a session without a country of the list (the editor's canvas) starts on the
     * store's country instead of the first one in alphabetical order («Samoa Americana»).
     *
     * @param array $countries the store's countries ({@see \SDK\Dtos\Settings\CountrySettings}), in their order
     * @param string[] $wanted country codes, best first; an empty one is skipped
     *
     * @return mixed the chosen country, or null without countries
     */
    public static function startCountry(array $countries, array $wanted): mixed {
        foreach ($wanted as $code) {
            if ($code === '') {
                continue;
            }
            foreach ($countries as $country) {
                if ($country->getCode() === $code) {
                    return $country;
                }
            }
        }
        return $countries[0] ?? null;
    }

    /** @return array the first-level locations (provinces) of the country, as the FWK's forms load them. */
    private function countryLocations(string $countryCode): array {
        $params = new LocationParametersGroup();
        $params->setCountryCode($countryCode);
        return Loader::service(Services::GEOLOCATION)->getLocations($params)->getItems();
    }

    /** LMS location-search mode: ZIP+city license wins, else city, else '' (no license). */
    private function locationMode(): string {
        if (LmsService::getLocationSearchZipCityLicense()) {
            return LmsService::LOCATION_SEARCH_ZIP_CITY;
        }
        if (LmsService::getLocationSearchCityLicense()) {
            return LmsService::LOCATION_SEARCH_CITY;
        }
        return '';
    }
}
