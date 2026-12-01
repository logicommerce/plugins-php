<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Providers;

use Plugins\ComLogicommerceMagicfront\Core\Checkout\CheckoutRoute;
use Plugins\ComLogicommerceMagicfront\Core\CompanyAccount\CompanyDivisionEditService;
use Plugins\ComLogicommerceMagicfront\Core\CompanyAccount\CompanyEmployeesService;
use Plugins\ComLogicommerceMagicfront\Core\CompanyAccount\CompanyRolesService;
use Plugins\ComLogicommerceMagicfront\Core\CompanyAccount\CompanyStructureService;
use Plugins\ComLogicommerceMagicfront\Core\CompanyAccount\UsedAccountsService;
use Plugins\ComLogicommerceMagicfront\Core\FilterInput\ServiceDataFilters;
use Plugins\ComLogicommerceMagicfront\Core\PasswordReset\PasswordResetService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PageRelationResolver;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Enums\ServiceData;
use Plugins\ComLogicommerceMagicfront\Services\AccountService;
use Plugins\ComLogicommerceMagicfront\Services\BasketService;
use Plugins\ComLogicommerceMagicfront\Services\DiscountService;
use Plugins\ComLogicommerceMagicfront\Services\OrderService;
use Plugins\ComLogicommerceMagicfront\Services\PluginService;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use Plugins\ComLogicommerceMagicfront\Services\UserService;
use SDK\Core\Dtos\Element;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Enums\RouteType;
use SDK\Services\Parameters\Groups\Account\AccountOrderParametersGroup;
use SDK\Services\Parameters\Groups\Account\GetAccountInvoicingAddressParametersGroup;
use SDK\Services\Parameters\Groups\Account\GetAccountShippingAddressParametersGroup;
use SDK\Services\Parameters\Groups\LinkedParametersGroup;
use SDK\Services\Parameters\Groups\User\RewardPointsParametersGroup;
use SDK\Services\Parameters\Groups\User\SalesAgentCustomersParametersGroup;
use SDK\Services\Parameters\Groups\User\SalesAgentSalesParametersGroup;
use SDK\Services\Parameters\Groups\User\SaveForLaterListRowsParametersGroup;
use SDK\Services\Parameters\Groups\User\ShoppingListsParametersGroup;
use SDK\Services\Parameters\Groups\User\SubscriptionsParametersGroup;
use SDK\Services\Parameters\Groups\User\UserVouchersParametersGroup;

/**
 * The data the widgets read from the store's API (`page.service.<key>`), fetched only when a template reads it.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Providers
 */
class ServiceDataRegistry {

    /**
     * page.service key => where its data comes from. One key, one API answer; the key is also the mark in
     * `page.loadedData`.
     * - `service`: the plugin service.
     * - `request`: the SDK method that adds the key's request to the render's one batch, with `parameters` (the
     *   parameters group, filled from the widget by {@see WidgetServiceTrait::generateParametersGroupFromWidget()})
     *   and `filters` (the {@see ServiceDataFilters} method that gives the request's parameters it takes and their
     *   defaults). What it was asked with is `page.serviceRequest.<key>`.
     * - `path`: the service's method that gives the request's path arguments (name of the SDK method's argument =>
     *   value), when they come from the request (the division whose orders a company asks for, `idUsed`). They go to
     *   the SDK method by name and into `page.serviceRequest.<key>` next to the parameters.
     * - `add`: the service's own method that adds the request, when the SDK method needs more than that.
     * - `read`: the service's method that makes the data of the answer, when it is not the answer as it comes.
     * - `get`: the service's method that fetches the data on its own, outside the batch.
     * - `settings`: the family of the widget whose settings (page size, sort) the fetch takes, when it is not the key's
     *   own: the rows of a shopping list are paged by the `pagination` piece of their anchor, shoppingList, not of the
     *   rows piece inside it.
     *
     * @var array
     */
    private const SOURCES = [
        ServiceData::ACCOUNT_LOGIN => ['service' => PluginService::class, 'get' => 'getWidgetAccountLogin'],
        ServiceData::EXPRESS_CHECKOUT => ['service' => PluginService::class, 'get' => 'getWidgetExpressCheckout'],
        ServiceData::REWARD_POINTS_PLUGINS => ['service' => PluginService::class, 'get' => 'getWidgetRewardPointsPlugins'],
        ServiceData::PAYMENT_CARDS => ['service' => PluginService::class, 'get' => 'getWidgetPaymentCards'],
        ServiceData::INVOICING_ADDRESSES => ['service' => AccountService::class, 'request' => 'addGetInvoicingAddresses', 'parameters' => GetAccountInvoicingAddressParametersGroup::class],
        ServiceData::SHIPPING_ADDRESSES => ['service' => AccountService::class, 'request' => 'addGetShippingAddresses', 'parameters' => GetAccountShippingAddressParametersGroup::class],
        ServiceData::ORDERS => ['service' => AccountService::class, 'request' => 'addGetOrders', 'path' => 'getWidgetOrdersPath', 'parameters' => AccountOrderParametersGroup::class, 'filters' => 'orders'],
        // The Summary's last order: one order of the customer's own account (no `path`: never a division of the URL), newest first.
        ServiceData::LAST_ORDER => ['service' => AccountService::class, 'request' => 'addGetOrders', 'parameters' => AccountOrderParametersGroup::class, 'filters' => 'lastOrder'],
        ServiceData::REGISTERED_USER_DATA => ['service' => AccountService::class, 'add' => 'addGetWidgetRegisteredUserData'],
        ServiceData::REGISTERED_USER_PROFILE => ['service' => AccountService::class, 'request' => 'addGetRegisteredUsersMe'],
        ServiceData::SALES_AGENT_CUSTOMERS => ['service' => AccountService::class, 'request' => 'addGetSalesAgentCustomers', 'parameters' => SalesAgentCustomersParametersGroup::class, 'filters' => 'salesAgentCustomers'],
        ServiceData::SALES_AGENT_SALES => ['service' => AccountService::class, 'request' => 'addGetSalesAgentSales', 'parameters' => SalesAgentSalesParametersGroup::class, 'filters' => 'salesAgentSales'],
        ServiceData::ORDER => ['service' => OrderService::class, 'add' => 'addGetWidgetOrder'],
        ServiceData::RICH_ORDER => ['service' => OrderService::class, 'get' => 'getWidgetRichOrder'],
        ServiceData::ORDER_INVOICES => ['service' => OrderService::class, 'add' => 'addGetWidgetOrderInvoices'],
        ServiceData::ORDER_RMAS => ['service' => OrderService::class, 'add' => 'addGetWidgetOrderRmas'],
        ServiceData::REWARD_POINTS => ['service' => UserService::class, 'request' => 'addGetRewardPoints', 'parameters' => RewardPointsParametersGroup::class, 'filters' => 'wholeList'],
        ServiceData::RMAS => ['service' => UserService::class, 'request' => 'addGetRMAs'],
        ServiceData::SAVE_FOR_LATER => ['service' => UserService::class, 'request' => 'addGetSaveForLaterListRows', 'parameters' => SaveForLaterListRowsParametersGroup::class, 'filters' => 'wholeList'],
        ServiceData::SHOPPING_LISTS => ['service' => UserService::class, 'request' => 'addGetShoppingLists', 'parameters' => ShoppingListsParametersGroup::class],
        ServiceData::SHOPPING_LIST_ROWS => ['service' => UserService::class, 'add' => 'addGetWidgetShoppingListRows', 'read' => 'getWidgetShoppingListRows', 'settings' => 'shoppingList'],
        ServiceData::STOCK_ALERTS => ['service' => UserService::class, 'request' => 'addGetStockAlerts'],
        ServiceData::SUBSCRIPTIONS => ['service' => UserService::class, 'request' => 'addGetSubscriptions', 'parameters' => SubscriptionsParametersGroup::class],
        ServiceData::VOUCHER_CODES => ['service' => UserService::class, 'request' => 'addGetVouchers', 'parameters' => UserVouchersParametersGroup::class, 'filters' => 'wholeList'],
        ServiceData::CHECKOUT_BASKET => ['service' => BasketService::class, 'get' => 'getWidgetCheckoutBasket'],
        ServiceData::CHECKOUT_WARNINGS => ['service' => BasketService::class, 'get' => 'getWidgetCheckoutWarnings'],
        ServiceData::CHECKOUT_PLACE_ORDER => ['service' => BasketService::class, 'get' => 'getWidgetCheckoutPlaceOrder'],
        ServiceData::CHECKOUT_PAYMENTS => ['service' => BasketService::class, 'get' => 'getWidgetCheckoutPayments'],
        ServiceData::CHECKOUT_SHIPPINGS => ['service' => BasketService::class, 'get' => 'getWidgetCheckoutShippings'],
        ServiceData::CHECKOUT_LINKEDS => ['service' => BasketService::class, 'request' => 'addGetLinkedProducts', 'parameters' => LinkedParametersGroup::class],
        ServiceData::CHECKOUT_SELECTABLE_GIFTS => ['service' => DiscountService::class, 'get' => 'getWidgetCheckoutSelectableGifts'],
        // The account sections of the account branch (E22 phases 8 and 9): each its own call, outside the batch.
        ServiceData::PASSWORD_RESET => ['service' => PasswordResetService::class, 'get' => 'fetchForWidget'],
        ServiceData::USED_ACCOUNTS => ['service' => UsedAccountsService::class, 'get' => 'fetchForWidget'],
        ServiceData::COMPANY_EMPLOYEES => ['service' => CompanyEmployeesService::class, 'get' => 'fetchForWidget'],
        ServiceData::COMPANY_ROLES => ['service' => CompanyRolesService::class, 'get' => 'fetchForWidget'],
        ServiceData::COMPANY_STRUCTURE => ['service' => CompanyStructureService::class, 'get' => 'fetchForWidget'],
        ServiceData::DIVISION_EDIT => ['service' => CompanyDivisionEditService::class, 'get' => 'fetchForWidget'],
    ];

    private const BATCH_NAME = 'mffService_';

    /**
     * Sources fetched without a session.
     *
     * @var string[]
     */
    private const WITHOUT_ACCOUNT = [
        ServiceData::ACCOUNT_LOGIN,
        ServiceData::CHECKOUT_BASKET,
        ServiceData::CHECKOUT_WARNINGS,
        ServiceData::CHECKOUT_PLACE_ORDER,
        ServiceData::CHECKOUT_PAYMENTS,
        ServiceData::CHECKOUT_SHIPPINGS,
        ServiceData::CHECKOUT_LINKEDS,
        ServiceData::CHECKOUT_SELECTABLE_GIFTS,
        // The e-mail link is opened by someone who has not signed in (#4509).
        ServiceData::PASSWORD_RESET,
        ServiceData::EXPRESS_CHECKOUT,
        ServiceData::REWARD_POINTS_PLUGINS,
    ];

    /**
     * Sources fetched in the editor canvas too: the store's configuration, never a shopper's data. The canvas shows the
     * merchant only the sign-in connectors (accountLoginOauth) and the express checkouts the store has on, painted by
     * each plugin's own twig, so a button that the store will not show is not drawn there either. Every other source
     * stays out of the canvas: it gets MagicFront's samples ({@see AccountSample}).
     *
     * @var string[]
     */
    private const IN_CANVAS = [
        ServiceData::ACCOUNT_LOGIN,
        ServiceData::EXPRESS_CHECKOUT,
    ];

    /** Marks a widget that loads its own content after the page loads. */
    private const DEFERRED = 'data-mff-defer';

    private const READ = '/\bpage\.service(?:\.(\w+)|\[\s*([\'"])(\w+)\2\s*\])/';

    private const COMMENT = '/\{#.*?#\}/s';

    /**
     * Returns the page.service keys the sources fill.
     *
     * @return string[]
     */
    public static function keys(): array {
        return array_keys(self::SOURCES);
    }

    /** Whether $source is fetched in the editor canvas too ({@see self::IN_CANVAS}). */
    public static function inCanvas(string $source): bool {
        return in_array($source, self::IN_CANVAS, true);
    }

    /**
     * Returns the sources whose page.service keys the template code reads, Twig comments left out.
     *
     * @param string $html
     *
     * @return string[]
     */
    public static function sourcesRead(string $html): array {
        if (!str_contains($html, 'page.service')) {
            return [];
        }
        preg_match_all(self::READ, preg_replace(self::COMMENT, '', $html), $matches, PREG_SET_ORDER);
        $sources = [];
        foreach ($matches as $match) {
            $source = self::sourceOf($match[1] !== '' ? $match[1] : $match[3]);
            if ($source !== null) {
                $sources[$source] = true;
            }
        }
        return array_keys($sources);
    }

    /**
     * Fetches the sources the readers' templates read, those with a batch request all in one batch, and attaches them
     * to every page of $pages.
     *
     * @param ElementCollection $pages
     * @param array $readers [widget, template html] of each widget of the render
     * @param bool|NULL $logged
     * @param bool $fullRender
     * @param bool $canvas the editor canvas: only the sources of {@see self::IN_CANVAS}
     */
    public static function attachRead(ElementCollection $pages, array $readers, ?bool $logged, bool $fullRender, bool $canvas = false): void {
        $bySource = [];
        foreach ($readers as [$widget, $html]) {
            foreach (self::sourcesRead($html) as $source) {
                if (!$canvas || self::inCanvas($source)) {
                    $bySource[$source][] = [$widget, $html];
                }
            }
        }
        $requests = new BatchRequests();
        $batched = [];
        foreach ($bySource as $source => $sourceReaders) {
            if ($logged === false && !in_array($source, self::WITHOUT_ACCOUNT, true)) {
                continue;
            }
            if ($fullRender && self::deferred($sourceReaders)) {
                continue;
            }
            $widget = self::settingsReader($source, $sourceReaders);
            $definition = self::SOURCES[$source];
            if (isset($definition['get'])) {
                self::attach($pages, $source, $definition['service']::getInstance()->{$definition['get']}($widget));
                continue;
            }
            self::addRequest($pages, $requests, $source, $widget);
            $batched[$source] = $widget;
        }
        if ($batched === []) {
            return;
        }
        $answers = BatchService::getInstance()->send($requests);
        foreach ($batched as $source => $widget) {
            $answer = $answers[self::BATCH_NAME . $source] ?? null;
            $definition = self::SOURCES[$source];
            if (isset($definition['read'])) {
                self::attach($pages, $source, $definition['service']::getInstance()->{$definition['read']}($answer, $widget));
            } else {
                self::attach($pages, $source, $answer instanceof Element && $answer->getError() === null ? $answer->toArray() : null);
            }
        }
    }

    /**
     * Adds the source's request to the batch, and attaches to $pages the parameters it is asked with.
     *
     * @param ElementCollection $pages
     * @param BatchRequests $requests
     * @param string $source
     * @param PluginPage $widget
     */
    private static function addRequest(ElementCollection $pages, BatchRequests $requests, string $source, PluginPage $widget): void {
        $definition = self::SOURCES[$source];
        $service = $definition['service']::getInstance();
        if (isset($definition['add'])) {
            // An `add` method builds its own request; one that returns what it asked publishes it, like the sources below.
            $asked = $service->{$definition['add']}($requests, self::BATCH_NAME . $source, $widget);
            if (is_array($asked)) {
                PageRelationResolver::attachWidgetData($pages, ['addServiceRequest' => [$source => $asked]]);
            }
            return;
        }
        if (!isset($definition['parameters'])) {
            $service->{$definition['request']}($requests, self::BATCH_NAME . $source);
            return;
        }
        [$filters, $defaults] = isset($definition['filters']) ? ServiceDataFilters::{$definition['filters']}() : [[], []];
        $params = new $definition['parameters']();
        $service->generateParametersGroupFromWidget($params, $widget, $filters, $defaults);
        $path = isset($definition['path']) ? $service->{$definition['path']}() : [];
        $service->{$definition['request']}($requests, self::BATCH_NAME . $source, ...$path, params: $params);
        PageRelationResolver::attachWidgetData($pages, ['addServiceRequest' => [$source => $path + $params->toArray()]]);
    }

    private static function attach(ElementCollection $pages, string $source, ?array $data): void {
        if ($data !== null) {
            PageRelationResolver::attachWidgetData($pages, ['addService' => [$source => $data], 'addLoadedData' => $source]);
        }
    }

    /**
     * Returns the widget whose settings (page size, sort) the fetch takes: the widget of the source's `settings` family
     * (else the source's own) first, else the first reader.
     *
     * @param string $source
     * @param array $readers
     *
     * @return PluginPage
     */
    private static function settingsReader(string $source, array $readers): PluginPage {
        $family = self::SOURCES[$source]['settings'] ?? $source;
        foreach ($readers as [$reader]) {
            if ((string) $reader->getCustomType() === $family) {
                return $reader;
            }
        }
        return $readers[0][0];
    }

    /** Whether every reader loads its own content later; only on the one-page checkout, the step routes bind at load. */
    private static function deferred(array $readers): bool {
        if (CheckoutRoute::current() !== RouteType::CHECKOUT) {
            return false;
        }
        foreach ($readers as $reader) {
            if (!str_contains($reader[1], self::DEFERRED)) {
                return false;
            }
        }
        return true;
    }

    private static function sourceOf(string $key): ?string {
        return isset(self::SOURCES[$key]) ? $key : null;
    }
}
