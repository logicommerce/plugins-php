<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use FWK\Enums\RouteType;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\GuestAccountUrl;
use SDK\Core\Enums\Enum;

/**
 * Native account/user PAGE route types that the MagicFront account takeover folds into the single
 * account page: when `mff_USER_AREA` is published, each of these routes 302-redirects to
 * `/accounts/used?mfPanel=<section>` (empty section = the landing, no panel), as long as the published page has that
 * section (D7-a, {@see \Plugins\ComLogicommerceMagicfront\Core\Resources\AccountPanelUrl}). Only display/panel
 * routes are listed — functional flows (oauth callback, complete-account, newsletter unsubscribe) and routes
 * with no MFF panel (policies/wishlist/welcome/…) are intentionally absent so they keep running their native
 * controller. The pages of a visitor who has not signed in (lost password, new password, verify the e-mail) are
 * apart, in {@see self::GUEST}, and so are the company pages, in {@see self::COMPANY}: they go to the account page only
 * on their own conditions.
 *
 * Consumed by {@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\AccountRedirectController}
 * (reads the panel by the request's route type) and by
 * {@see \Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties} (adds these to the
 * override gates when the account page is published).
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class AccountRedirectRoutes extends Enum {

    /** Native route type => mfPanel section key ('' = account landing default). */
    public const PANEL = [
        RouteType::USER => '',
        RouteType::USER_ADDRESS_BOOK => 'addresses',
        RouteType::ACCOUNT_ADDRESSES => 'addresses',
        RouteType::USER_ADDRESS_BOOK_ADD => 'addresses',
        RouteType::ACCOUNT_ADDRESS_CREATE => 'addresses',
        RouteType::USER_ADDRESS_BOOK_EDIT => 'addresses',
        RouteType::ACCOUNT_ADDRESS => 'addresses',
        RouteType::USER_CHANGE_PASSWORD => 'changePassword',
        RouteType::REGISTERED_USER_CHANGE_PASSWORD => 'changePassword',
        RouteType::USER_ORDERS => 'orders',
        RouteType::ACCOUNT_ORDERS => 'orders',
        RouteType::USER_ORDER => 'orders',
        RouteType::ACCOUNT_ORDER => 'orders',
        RouteType::USER_RMAS => 'rmas',
        RouteType::ACCOUNT_RMAS => 'rmas',
        RouteType::USER_REWARD_POINTS => 'rewardPoints',
        RouteType::ACCOUNT_REWARD_POINTS => 'rewardPoints',
        RouteType::USER_VOUCHER_CODES => 'voucherCodes',
        RouteType::ACCOUNT_VOUCHER_CODES => 'voucherCodes',
        RouteType::USER_SUBSCRIPTIONS => 'subscriptions',
        RouteType::ACCOUNT_REGISTERED_USER_SUBSCRIPTIONS => 'subscriptions',
        RouteType::USER_STOCK_ALERTS => 'stockAlerts',
        RouteType::ACCOUNT_REGISTERED_USER_STOCK_ALERTS => 'stockAlerts',
        RouteType::USER_PAYMENT_CARDS => 'paymentCards',
        RouteType::ACCOUNT_REGISTERED_USER_PAYMENT_CARDS => 'paymentCards',
        RouteType::USER_SHOPPING_LISTS => 'shoppingLists',
        RouteType::ACCOUNT_REGISTERED_USER_SHOPPING_LISTS => 'shoppingLists',
        RouteType::USER_DELETE_ACCOUNT => 'deleteAccount',
        RouteType::ACCOUNT_DELETE => 'deleteAccount',
        RouteType::USER_SALES_AGENT => 'salesAgent',
        RouteType::REGISTERED_USER_SALES_AGENT => 'salesAgent',
        RouteType::USER_SALES_AGENT_CUSTOMERS => 'salesAgentCustomers',
        RouteType::REGISTERED_USER_SALES_AGENT_CUSTOMERS => 'salesAgentCustomers',
        RouteType::USER_SALES_AGENT_SALES => 'salesAgentSales',
        RouteType::REGISTERED_USER_SALES_AGENT_SALES => 'salesAgentSales',
        RouteType::REGISTERED_USER => 'editDataUser',
        RouteType::USER_CREATE_ACCOUNT => 'register',
        RouteType::ACCOUNT_CREATE => 'register',
    ];

    /**
     * The store's sign-in and create-account pages => the account page section that paints them. They stay in
     * {@see self::PANEL}: with a session they go to the account page as always. Without one, only when the published
     * page can paint that form ({@see GuestAccountUrl::accessTakenOver()}, #9892); otherwise LogiCommerce serves them.
     */
    public const ACCESS = [
        RouteType::USER => GuestAccountUrl::LOGIN,
        RouteType::USER_CREATE_ACCOUNT => GuestAccountUrl::REGISTER,
        RouteType::ACCOUNT_CREATE => GuestAccountUrl::REGISTER,
    ];

    /** @return string[] the route types folded into the MFF account page. */
    /**
     * The store's address of ONE order. It goes to the order detail section when the published account page has it,
     * and LogiCommerce keeps serving it for its «view order» popup and a guest's order
     * ({@see \Plugins\ComLogicommerceMagicfront\Core\Resources\OrderDetailUrl}, #4508).
     */
    public const ORDER = [RouteType::USER_ORDER, RouteType::ACCOUNT_ORDER];

    /**
     * The store's pages of a visitor who has not signed in => the account page section that paints them (E22 phase 8,
     * #4509). Unlike {@see self::PANEL}, they go there only without a session and only when the published account page
     * has that section ({@see GuestAccountUrl::section()}); otherwise LogiCommerce keeps serving them, as before.
     */
    public const GUEST = [
        RouteType::USER_LOST_PASSWORD => GuestAccountUrl::LOST_PASSWORD,
        RouteType::REGISTERED_USER_LOST_PASSWORD => GuestAccountUrl::LOST_PASSWORD,
        RouteType::CHANGE_PASSWORD_ANONYMOUS => GuestAccountUrl::NEW_PASSWORD,
        RouteType::USER_VERIFY_ACCOUNT => GuestAccountUrl::VERIFY_ACCOUNT,
        RouteType::ACCOUNT_VERIFY => GuestAccountUrl::VERIFY_ACCOUNT,
    ];

    /**
     * The store's company pages => the account page section that paints them (E22 phase 9, #4510). Like
     * {@see self::GUEST}, they go there only when the published account page has that section
     * ({@see CompanyAccountUrl::section()}); otherwise LogiCommerce keeps serving them, as before.
     */
    public const COMPANY = [
        RouteType::ACCOUNT_REGISTERED_USERS => CompanyAccountUrl::EMPLOYEES,
        RouteType::ACCOUNT_COMPANY_ROLES => CompanyAccountUrl::COMPANY_ROLES,
        RouteType::ACCOUNT_COMPANY_STRUCTURE => CompanyAccountUrl::COMPANY_STRUCTURE,
        RouteType::USED_ACCOUNT_SWITCH => CompanyAccountUrl::USED_ACCOUNT_SWITCH,
    ];

    public static function types(): array {
        return array_keys(self::PANEL);
    }

    /** @return string[] the store's pages of a visitor who has not signed in ({@see self::GUEST}). */
    public static function guestTypes(): array {
        return array_keys(self::GUEST);
    }

    /** @return string[] the store's company pages ({@see self::COMPANY}). */
    public static function companyTypes(): array {
        return array_keys(self::COMPANY);
    }

    /** @return string[] the pages that go to the account page only on their own conditions: GUEST and COMPANY. */
    public static function conditionalTypes(): array {
        return array_merge(self::guestTypes(), self::companyTypes());
    }
}
