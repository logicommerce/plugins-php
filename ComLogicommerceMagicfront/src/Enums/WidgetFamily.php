<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * This is the 'WidgetFamily' class.
 * It holds the names of the widget families the plugin reads from a published page (the widgetTemplateId of the
 * magicfront-backend catalog, widgets/<family>/v<N>.json). A name already published is never renamed: published pages
 * carry it.
 *
 * @see \Plugins\ComLogicommerceMagicfront\Core\Theme\FormWidgetFields
 * @see \Plugins\ComLogicommerceMagicfront\Core\Theme\MagicfrontTc::getCaptchaFamilies()
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class WidgetFamily extends Enum {

    public const ACCOUNT_EDIT = 'accountEdit';

    public const ACCOUNT_LOGIN = 'accountLogin';

    public const ACCOUNT_LOGIN_FORM = 'accountLoginForm';

    public const ACCOUNT_PANEL = 'accountPanel';

    public const ACCOUNT_REGISTER = 'accountRegister';

    public const ADDRESS_SECTION = 'addressSection';

    public const BLOG_SUBSCRIBE = 'blogSubscribe';

    public const CHANGE_PASSWORD = 'changePassword';

    public const CHECKOUT_ACCOUNT_CREATION = 'checkoutAccountCreation';

    public const CHECKOUT_CUSTOM_TAGS = 'checkoutCustomTags';

    public const CHECKOUT_EXPRESS = 'checkoutExpress';

    public const CHECKOUT_FORM_FIELD = 'checkoutFormField';

    public const CHECKOUT_GENDER_FIELD = 'checkoutGenderField';

    public const CHECKOUT_NEWSLETTER_CHECK = 'checkoutNewsletterCheck';

    public const CHECKOUT_PROGRESS = 'checkoutProgress';

    public const CHECKOUT_SCREEN = 'checkoutScreen';

    public const CHECKOUT_SHIPPING_TOGGLE = 'checkoutShippingToggle';

    public const CHECKOUT_USER_TYPES = 'checkoutUserTypes';

    public const COMPANY_EMPLOYEES = 'companyEmployees';

    public const CONTACT_FORM = 'contactForm';

    public const CONTACT_FORM_FIELD = 'contactFormField';

    public const DELETE_ACCOUNT = 'deleteAccount';

    public const LOCATION = 'location';

    public const ONE_PAGE_CHECKOUT = 'onePageCheckout';

    public const ONE_PAGE_CHECKOUT_PAGE = 'onePageCheckoutPage';

    public const PASSWORD_RECOVER = 'passwordRecover';

    public const PASSWORD_RESET = 'passwordReset';

    public const PAYMENT_CARDS = 'paymentCards';

    public const POST_COMMENTS = 'postComments';

    public const POST_COMMENT_FORM = 'postCommentForm';

    public const PRODUCT_COMMENTS = 'productComments';

    public const PRODUCT_INQUIRY = 'productInquiry';

    public const PRODUCT_NOTIFY_ME = 'productNotifyMe';

    public const PRODUCT_RECOMMEND = 'productRecommend';

    public const PRODUCT_STOCK_ALERT = 'productStockAlert';

    public const PRODUCT_WISHLIST = 'productWishlist';

    public const REGISTERED_USER_PROFILE = 'registeredUserProfile';

    public const SHOPPING_LIST = 'shoppingList';

    public const SHOPPING_LIST_ROWS = 'shoppingListRows';
}
