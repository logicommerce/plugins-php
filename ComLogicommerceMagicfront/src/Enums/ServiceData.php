<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * This is the data the widgets read from the store's API, as `page.service.<key>`.
 *
 * @see Enum
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class ServiceData extends Enum {

    public const ACCOUNT_LOGIN = 'accountLogin';

    public const EXPRESS_CHECKOUT = 'expressCheckout';

    public const INVOICING_ADDRESSES = 'invoicingAddresses';

    public const SHIPPING_ADDRESSES = 'shippingAddresses';

    public const ORDERS = 'orders';

    /** The customer's newest order, for lastOrder@2: its own fetch, without the order list's filters (decision 45). */
    public const LAST_ORDER = 'lastOrder';

    public const ORDER = 'order';

    public const RICH_ORDER = 'richOrder';

    public const ORDER_INVOICES = 'orderInvoices';

    public const ORDER_RMAS = 'orderRmas';

    public const SHOPPING_LIST_ROWS = 'shoppingListRows';

    public const SHOPPING_LISTS = 'shoppingLists';

    public const REWARD_POINTS = 'rewardPoints';

    public const RMAS = 'rmas';

    public const SAVE_FOR_LATER = 'saveForLater';

    public const STOCK_ALERTS = 'stockAlerts';

    public const SUBSCRIPTIONS = 'subscriptions';

    public const PAYMENT_CARDS = 'paymentCards';

    public const REWARD_POINTS_PLUGINS = 'rewardPointsPlugins';

    public const SALES_AGENT_CUSTOMERS = 'salesAgentCustomers';

    public const SALES_AGENT_SALES = 'salesAgentSales';

    public const VOUCHER_CODES = 'voucherCodes';

    public const REGISTERED_USER_DATA = 'registeredUserData';

    public const REGISTERED_USER_PROFILE = 'registeredUserProfile';

    public const CHECKOUT_BASKET = 'checkoutBasket';

    public const CHECKOUT_WARNINGS = 'checkoutWarnings';

    public const CHECKOUT_PLACE_ORDER = 'checkoutPlaceOrder';

    public const CHECKOUT_PAYMENTS = 'checkoutPayments';

    public const CHECKOUT_SHIPPINGS = 'checkoutShippings';

    public const CHECKOUT_LINKEDS = 'checkoutLinkeds';

    public const CHECKOUT_SELECTABLE_GIFTS = 'checkoutSelectableGifts';

    /** The e-mail link of «set a new password» and «verify your e-mail» ({hash, valid}); read without a session (#4509). */
    public const PASSWORD_RESET = 'passwordReset';

    /** The accounts the user can use, for usedAccountSwitch (E22 phase 9, #4510). */
    public const USED_ACCOUNTS = 'usedAccounts';

    /** The company's employees, for companyEmployees. */
    public const COMPANY_EMPLOYEES = 'companyEmployees';

    /** The company's roles with their permissions, for companyRoles. */
    public const COMPANY_ROLES = 'companyRoles';

    /** The company's divisions as a tree, for companyStructure. */
    public const COMPANY_STRUCTURE = 'companyStructure';

    /** The edit form of one of the company's accounts, for companyDivisionEdit (#5336). */
    public const DIVISION_EDIT = 'divisionEdit';
}
