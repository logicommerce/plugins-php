<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use FWK\Core\Theme\Dtos\Configuration;
use FWK\Core\Theme\Dtos\FormAccount;
use FWK\Core\Theme\Dtos\FormAccountFields;
use FWK\Core\Theme\Dtos\FormContact;
use FWK\Core\Theme\Dtos\FormField;
use FWK\Core\Theme\Dtos\FormFieldsContact;
use FWK\Core\Theme\Dtos\FormFieldsSetUser;
use FWK\Core\Theme\Dtos\FormMaster;
use FWK\Core\Theme\Dtos\FormRegisteredUser;
use FWK\Core\Theme\Dtos\FormRegisteredUserFields;
use FWK\Core\Theme\Dtos\Forms;
use FWK\Core\Theme\Dtos\FormSetUser;
use FWK\Core\Theme\Dtos\FormSetUserFields;
use FWK\Core\Theme\Dtos\FormSetUserFieldsByUserType;
use FWK\Core\Theme\Dtos\FormSetUserFieldsByUserTypeElement;
use FWK\Core\Theme\Dtos\FormUseCaptcha;
use FWK\Enums\RouteType;
use FWK\Enums\RouteTypes\InternalAccount;
use FWK\Enums\RouteTypes\InternalBlog;
use FWK\Enums\RouteTypes\InternalCheckout;
use FWK\Enums\RouteTypes\InternalPage;
use FWK\Enums\RouteTypes\InternalProduct;
use FWK\Enums\RouteTypes\InternalUser;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use SDK\Enums\UserType;

/**
 * This is the 'MagicfrontTc' class.
 * It is the theme configuration (Tc) the MagicFront forms need, written as the Tc is: for the submit route of each
 * form, the fields that form can post, taken when the published form widget has them (FormWidgetFields) and required
 * when it requires them, and left out when it does not; the same for the user types. TcModifier merges it into the
 * store's Tc on that route when a MagicFront form sent the submit: the form posts its widget id in FORM_WIDGET_FIELD.
 * The address book modal the widget paints itself, which the page cannot tell, takes every address field. The fields
 * no MagicFront form posts (vies, re, godfatherCode…) are listed too, so they are left out. On the submit of a form
 * LogiCommerce protects with its captcha, `forms.useCaptcha.<form>` is what the widget that sent it says, when it is
 * of a family that submits that form (CAPTCHA_FAMILIES_BY_ROUTE: form => families; CaptchaRule). A form that can sit
 * on any page (the contact form, POSTED_FORM_FAMILIES) is the published widget the submit names (PostedWidget), and its
 * route takes the fields of its pieces (ContactFormFields): the theme drops the data it does not include, and empties
 * (drops) a required one that arrives empty; the widget's own fields refuse an empty required one in the browser.
 *
 * @see MagicfrontTc::getRouteTc()
 * @see MagicfrontTc::getCaptchaTc()
 * @see TcModifier
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
abstract class MagicfrontTc {

    public const FORM_WIDGET_FIELD = 'mfFormWidget';

    public const ACCOUNT_FIELDS = [
        FormAccountFields::DATE_ADDED,
        FormAccountFields::DESCRIPTION,
        FormAccountFields::EMAIL,
        FormAccountFields::IMAGE,
        FormAccountFields::LAST_USED,
        FormAccountFields::P_ID,
        FormAccountFields::STATUS,
        FormAccountFields::TYPE
    ];

    private const USER_FIELDS = [
        FormFieldsSetUser::ADDRESS,
        FormFieldsSetUser::ADDRESS_ADDITIONAL_INFORMATION,
        FormFieldsSetUser::BIRTHDAY,
        FormFieldsSetUser::COMPANY,
        FormFieldsSetUser::CUSTOM_TAGS,
        FormFieldsSetUser::EMAIL,
        FormFieldsSetUser::FAX,
        FormFieldsSetUser::FIRST_NAME,
        FormFieldsSetUser::GENDER,
        FormFieldsSetUser::GODFATHER_CODE,
        FormFieldsSetUser::IMAGE,
        FormFieldsSetUser::LAST_NAME,
        FormFieldsSetUser::LOCATION,
        FormFieldsSetUser::MOBILE,
        FormFieldsSetUser::NICK,
        FormFieldsSetUser::NIF,
        FormFieldsSetUser::NUMBER,
        FormFieldsSetUser::P_ID,
        FormFieldsSetUser::PASSWORD,
        FormFieldsSetUser::PASSWORD_RETYPE,
        FormFieldsSetUser::PHONE,
        FormFieldsSetUser::RE,
        FormFieldsSetUser::SUBSCRIBED,
        FormFieldsSetUser::USE_SHIPPING_ADDRESS,
        FormFieldsSetUser::VAT,
        FormFieldsSetUser::VIES
    ];

    private const ADDRESS_FIELDS = [
        FormFieldsSetUser::ADDRESS,
        FormFieldsSetUser::ADDRESS_ADDITIONAL_INFORMATION,
        FormFieldsSetUser::ALIAS,
        FormFieldsSetUser::COMPANY,
        FormFieldsSetUser::FAX,
        FormFieldsSetUser::FIRST_NAME,
        FormFieldsSetUser::LAST_NAME,
        FormFieldsSetUser::LOCATION,
        FormFieldsSetUser::MOBILE,
        FormFieldsSetUser::NIF,
        FormFieldsSetUser::NUMBER,
        FormFieldsSetUser::PHONE,
        FormFieldsSetUser::RE,
        FormFieldsSetUser::VAT,
        FormFieldsSetUser::VIES
    ];

    /**
     * The names the contact form always takes, not required unless a piece asks for them: LogiCommerce writes the name of its
     * contact email as firstName + ' ' + lastName, and a name that does not arrive is null there («Ana null»). The
     * contactForm widget posts the ones it has no piece for empty, which only a field the Tc includes lets through.
     */
    public const CONTACT_NAMES = [FormFieldsContact::FIRST_NAME => false, FormFieldsContact::LAST_NAME => false];

    /** The data LogiCommerce's contact form takes (FWK FormFieldsContact, but its separators). */
    public const CONTACT_FIELDS = [
        FormFieldsContact::ADDRESS,
        FormFieldsContact::ADDRESS_ADDITIONAL_INFORMATION,
        FormFieldsContact::CITY,
        FormFieldsContact::COMMENT,
        FormFieldsContact::COMPANY,
        FormFieldsContact::EMAIL,
        FormFieldsContact::FAX,
        FormFieldsContact::FIRST_NAME,
        FormFieldsContact::LAST_NAME,
        FormFieldsContact::MOBILE,
        FormFieldsContact::MOTIVE_ID,
        FormFieldsContact::NIF,
        FormFieldsContact::NUMBER,
        FormFieldsContact::PHONE,
        FormFieldsContact::POSTAL_CODE,
        FormFieldsContact::STATE,
        FormFieldsContact::VAT
    ];

    private const UNPOSTED_ADDRESS_FIELDS = [
        FormFieldsSetUser::RE,
        FormFieldsSetUser::VIES
    ];

    private const REGISTERED_USER_FIELDS = [
        FormRegisteredUserFields::BIRTHDAY,
        FormRegisteredUserFields::FIRST_NAME,
        FormRegisteredUserFields::GENDER,
        FormRegisteredUserFields::JOB,
        FormRegisteredUserFields::LAST_NAME,
        FormRegisteredUserFields::REGISTERED_USER_EMAIL,
        FormRegisteredUserFields::REGISTERED_USER_IMAGE,
        FormRegisteredUserFields::REGISTERED_USER_P_ID,
        FormRegisteredUserFields::REGISTERED_USER_USERNAME,
        FormRegisteredUserFields::ROLE,
        FormRegisteredUserFields::SUBSCRIBED,
        FormRegisteredUserFields::VIES
    ];

    private const USER_ROUTES = [
        InternalCheckout::ADD_CUSTOMER,
        InternalCheckout::OSC_RECALCULATE,
        InternalCheckout::NEXT_STEP,
        InternalUser::ADD_USER
    ];

    private const ROUTE_FAMILIES = [
        InternalCheckout::ADD_CUSTOMER => [WidgetFamily::ONE_PAGE_CHECKOUT, WidgetFamily::ACCOUNT_REGISTER],
        InternalCheckout::OSC_RECALCULATE => [WidgetFamily::ONE_PAGE_CHECKOUT, WidgetFamily::ACCOUNT_REGISTER],
        InternalCheckout::NEXT_STEP => [WidgetFamily::ONE_PAGE_CHECKOUT, WidgetFamily::ACCOUNT_REGISTER],
        InternalUser::ADD_USER => [WidgetFamily::ACCOUNT_REGISTER],
        InternalUser::SET_ADDRESS_BOOK => [WidgetFamily::ADDRESS_SECTION],
        InternalAccount::UPDATE_ACCOUNT => [WidgetFamily::ACCOUNT_EDIT],
        InternalAccount::UPDATE_REGISTERED_USER => [WidgetFamily::REGISTERED_USER_PROFILE]
    ];

    private const CAPTCHA_FAMILIES_BY_ROUTE = [
        InternalUser::LOGIN => [FormUseCaptcha::LOGIN => [WidgetFamily::ACCOUNT_LOGIN, WidgetFamily::ACCOUNT_LOGIN_FORM, WidgetFamily::ACCOUNT_PANEL, WidgetFamily::CHECKOUT_EXPRESS]],
        InternalUser::LOST_PASSWORD => [FormUseCaptcha::LOST_PASSWORD => [WidgetFamily::PASSWORD_RECOVER]],
        InternalUser::NEW_PASSWORD => [FormUseCaptcha::NEW_PASSWORD => [WidgetFamily::PASSWORD_RESET]],
        InternalUser::UPDATE_PASSWORD => [FormUseCaptcha::UPDATE_PASSWORD => [WidgetFamily::CHANGE_PASSWORD]],
        InternalUser::DELETE_ACCOUNT => [FormUseCaptcha::DELETE_ACCOUNT => [WidgetFamily::DELETE_ACCOUNT]],
        InternalUser::DELETE_PAYMENT_CARD => [FormUseCaptcha::DELETE_PAYMENT_CARD => [WidgetFamily::PAYMENT_CARDS]],
        InternalUser::ADD_USER => [FormUseCaptcha::SET_USER => [WidgetFamily::ACCOUNT_REGISTER]],
        InternalUser::SET_SHOPPING_LIST => [FormUseCaptcha::SHOPPING_LIST => [WidgetFamily::PRODUCT_WISHLIST, WidgetFamily::SHOPPING_LIST]],
        InternalUser::SET_SHOPPING_LIST_ROW => [FormUseCaptcha::SHOPPING_LIST_ROW_NOTES => [WidgetFamily::PRODUCT_WISHLIST, WidgetFamily::SHOPPING_LIST, WidgetFamily::SHOPPING_LIST_ROWS]],
        InternalUser::SEND_SHOPPING_LIST_ROWS => [FormUseCaptcha::SEND_SHOPPING_LIST_ROWS => [WidgetFamily::SHOPPING_LIST]],
        InternalUser::DELETE_SHOPPING_LIST_ROWS => [FormUseCaptcha::DELETE_SHOPPING_LIST_ROWS => [WidgetFamily::PRODUCT_WISHLIST, WidgetFamily::SHOPPING_LIST]],
        InternalProduct::ADD_COMMENT => [FormUseCaptcha::COMMENT => [WidgetFamily::PRODUCT_COMMENTS]],
        InternalProduct::SET_CONTACT => [FormUseCaptcha::PRODUCT_CONTACT => [WidgetFamily::PRODUCT_INQUIRY]],
        InternalPage::SEND_CONTACT => [FormUseCaptcha::CONTACT => [WidgetFamily::CONTACT_FORM]],
        InternalProduct::SET_RECOMMEND => [FormUseCaptcha::RECOMMEND => [WidgetFamily::PRODUCT_RECOMMEND]],
        InternalProduct::SUBSCRIBE_STOCK => [FormUseCaptcha::STOCK_ALERT => [WidgetFamily::PRODUCT_NOTIFY_ME, WidgetFamily::PRODUCT_STOCK_ALERT]],
        InternalBlog::ADD_COMMENT => [FormUseCaptcha::COMMENT => [WidgetFamily::POST_COMMENTS]],
        InternalBlog::SUBSCRIBE => [FormUseCaptcha::BLOG_SUBSCRIBE => [WidgetFamily::BLOG_SUBSCRIBE]],
        InternalAccount::UPDATE_REGISTERED_USER => [FormUseCaptcha::SET_REGISTERED_USER => [WidgetFamily::REGISTERED_USER_PROFILE]],
        InternalAccount::CREATE_ACCOUNT_REGISTERED_USER => [FormUseCaptcha::ACCOUNT_REGISTERED_USER_CREATE => [WidgetFamily::COMPANY_EMPLOYEES]],
        InternalAccount::MOVE_ACCOUNT_REGISTERED_USER => [FormUseCaptcha::ACCOUNT_REGISTERED_USER_MOVE => [WidgetFamily::COMPANY_EMPLOYEES]]
    ];

    /** The forms that can sit on any page: the route takes the fields of the published widget the submit names. */
    private const POSTED_FORM_FAMILIES = [
        InternalPage::SEND_CONTACT => [WidgetFamily::CONTACT_FORM]
    ];

    private const ROUTE_PAGES = [
        InternalCheckout::ADD_CUSTOMER => [RouteType::CHECKOUT],
        InternalCheckout::OSC_RECALCULATE => [RouteType::CHECKOUT],
        InternalCheckout::NEXT_STEP => [RouteType::CHECKOUT],
        InternalUser::ADD_USER => [RouteType::ACCOUNT, RouteType::CHECKOUT],
        InternalUser::SET_ADDRESS_BOOK => [RouteType::ACCOUNT, RouteType::CHECKOUT],
        InternalAccount::UPDATE_ACCOUNT => [RouteType::ACCOUNT],
        InternalAccount::UPDATE_REGISTERED_USER => [RouteType::ACCOUNT]
    ];

    /**
     * Returns the Tc the given internal route merges into the store's for a form with the given fields
     * (FormWidgetFields), empty when it merges none
     *
     * @param string $routeType
     * @param array $fields
     *
     * @return array
     */
    public static function getRouteTc(string $routeType, array $fields): array {
        if (in_array($routeType, self::USER_ROUTES, true)) {
            return self::getUserTc($fields);
        }
        if ($routeType === InternalUser::SET_ADDRESS_BOOK) {
            return self::getAddressBookTc($fields);
        }
        if ($routeType === InternalAccount::UPDATE_ACCOUNT) {
            return self::getAccountTc($fields);
        }
        if ($routeType === InternalAccount::UPDATE_REGISTERED_USER) {
            return self::getRegisteredUserTc($fields[FormWidgetFields::REGISTERED_USER][FormWidgetFields::NO_USER_TYPE] ?? []);
        }
        if ($routeType === InternalPage::SEND_CONTACT) {
            return [Configuration::FORMS => [Forms::CONTACT => [FormContact::FIELDS => self::getFieldsTc(self::CONTACT_FIELDS, $fields + self::CONTACT_NAMES)]]];
        }
        return [];
    }

    /**
     * Returns the Tc of the given route that takes no field, empty for the checkout recalculate
     *
     * @param string $routeType
     *
     * @return array
     */
    public static function getClosedRouteTc(string $routeType): array {
        if ($routeType === InternalCheckout::OSC_RECALCULATE) {
            return [];
        }
        if ($routeType === InternalUser::SET_ADDRESS_BOOK) {
            return self::getAddressBookTc([FormWidgetFields::SHIPPING => [FormWidgetFields::NO_USER_TYPE => []]]);
        }
        return self::getRouteTc($routeType, []);
    }

    /**
     * Returns the Tc the submit of the given internal route merges into the store's when the widget that sent it says
     * whether to ask for the captcha, empty when the route is no form a MagicFront widget protects with it
     *
     * @param string $routeType
     * @param bool $captcha
     *
     * @return array
     */
    public static function getCaptchaTc(string $routeType, bool $captcha): array {
        $forms = self::CAPTCHA_FAMILIES_BY_ROUTE[$routeType] ?? [];
        if ($forms === []) {
            return [];
        }
        return [Configuration::FORMS => [Forms::USE_CAPTCHA => [array_key_first($forms) => $captcha]]];
    }

    /**
     * Returns the widget families whose captcha setting decides the captcha of the given internal route, empty when
     * no MagicFront widget with that setting submits it
     *
     * @param string $routeType
     *
     * @return string[]
     */
    public static function getCaptchaFamilies(string $routeType): array {
        $forms = self::CAPTCHA_FAMILIES_BY_ROUTE[$routeType] ?? [];
        return $forms === [] ? [] : reset($forms);
    }

    /**
     * Returns the internal routes of the forms a MagicFront widget protects with the LogiCommerce captcha
     *
     * @return string[]
     */
    public static function getCaptchaRoutes(): array {
        return array_keys(self::CAPTCHA_FAMILIES_BY_ROUTE);
    }

    /**
     * Returns the widget families of the form of the given internal route that can sit on any page, empty when the route
     * has none: the published widget the submit names is that form (PostedWidget)
     *
     * @param string $routeType
     *
     * @return string[]
     */
    public static function getPostedFormFamilies(string $routeType): array {
        return self::POSTED_FORM_FAMILIES[$routeType] ?? [];
    }

    /**
     * Returns the internal routes of the forms that can sit on any page
     *
     * @return string[]
     */
    public static function getPostedFormRoutes(): array {
        return array_keys(self::POSTED_FORM_FAMILIES);
    }

    /**
     * Returns the MagicFront pages (their route types) where the form of the given internal route is, empty when the
     * route has no MagicFront form
     *
     * @param string $routeType
     *
     * @return string[]
     */
    public static function getRoutePages(string $routeType): array {
        return self::ROUTE_PAGES[$routeType] ?? [];
    }

    /**
     * Returns the widget families whose form posts to the given internal route
     *
     * @param string $routeType
     *
     * @return string[]
     */
    public static function getRouteFamilies(string $routeType): array {
        return self::ROUTE_FAMILIES[$routeType] ?? [];
    }

    /**
     * Returns the Tc of the customer form: its user types with their user fields, and its shipping fields
     *
     * @param array $fields
     *
     * @return array
     */
    private static function getUserTc(array $fields): array {
        $users = self::getByUserType($fields[FormWidgetFields::USER] ?? []);
        $byUserType = [];
        foreach (FormWidgetFields::USER_TYPES as $userType) {
            $byUserType[$userType] = [
                FormSetUserFieldsByUserType::INCLUDED => isset($users[$userType]),
                FormSetUserFieldsByUserType::USER => [
                    FormSetUserFieldsByUserTypeElement::FIELDS => self::getFieldsTc(self::USER_FIELDS, self::getUserTypeFields($fields[FormWidgetFields::USER] ?? [], $userType))
                ]
            ];
        }
        return [
            Configuration::FORMS => [
                Forms::SET_USER => [
                    FormSetUser::USER_FIELDS => [
                        FormSetUserFields::FIELDS_BY_USER_TYPE => $byUserType,
                        FormSetUserFields::SHIPPING_FIELDS => self::getFieldsTc(self::ADDRESS_FIELDS, $fields[FormWidgetFields::SHIPPING][FormWidgetFields::NO_USER_TYPE] ?? [])
                    ]
                ]
            ]
        ];
    }

    /**
     * Returns the Tc of the address book form: the section a composed modal has (billing by user type, or shipping) as
     * it has it and the other one closed, or every address field of both (but those no modal posts) for the modal the
     * widget paints itself. The customer fields, which a signed in submit also takes, are closed: the modal posts none
     *
     * @param array $fields
     *
     * @return array
     */
    private static function getAddressBookTc(array $fields): array {
        $every = array_fill_keys(array_diff(self::ADDRESS_FIELDS, self::UNPOSTED_ADDRESS_FIELDS), false);
        $billing = $fields === [] ? array_fill_keys(FormWidgetFields::USER_TYPES, $every) : ($fields[FormWidgetFields::BILLING] ?? null);
        $shipping = $fields === [] ? $every : ($fields[FormWidgetFields::SHIPPING][FormWidgetFields::NO_USER_TYPE] ?? []);
        $billingUserTypes = $billing === null ? [] : self::getByUserType($billing);
        $byUserType = [];
        $closedUser = [];
        foreach (FormWidgetFields::USER_TYPES as $userType) {
            $byUserType[$userType] = [
                FormSetUserFieldsByUserType::INCLUDED => isset($billingUserTypes[$userType]),
                FormSetUserFieldsByUserType::BILLING => [
                    FormSetUserFieldsByUserTypeElement::FIELDS => self::getFieldsTc(self::ADDRESS_FIELDS, self::getUserTypeFields($billing ?? [], $userType))
                ]
            ];
            $closedUser[$userType] = [
                FormSetUserFieldsByUserType::USER => [FormSetUserFieldsByUserTypeElement::FIELDS => self::getFieldsTc(self::USER_FIELDS, [])]
            ];
        }
        return [
            Configuration::FORMS => [
                Forms::SET_USER => [
                    FormSetUser::ADDRESSBOOK_FIELDS => [
                        FormSetUserFields::FIELDS_BY_USER_TYPE => $byUserType,
                        FormSetUserFields::SHIPPING_FIELDS => self::getFieldsTc(self::ADDRESS_FIELDS, $shipping)
                    ],
                    FormSetUser::USER_FIELDS => [
                        FormSetUserFields::FIELDS_BY_USER_TYPE => $closedUser
                    ]
                ]
            ]
        ];
    }

    /**
     * Returns the Tc of the account edit form: its account fields and its registered user fields
     *
     * @param array $fields
     *
     * @return array
     */
    private static function getAccountTc(array $fields): array {
        $tc = self::getRegisteredUserTc($fields[FormWidgetFields::REGISTERED_USER][FormWidgetFields::NO_USER_TYPE] ?? []);
        $tc[Configuration::FORMS][Forms::ACCOUNT][FormAccount::FIELDS] = self::getFieldsTc(self::ACCOUNT_FIELDS, $fields[FormWidgetFields::ACCOUNT][FormWidgetFields::NO_USER_TYPE] ?? []);
        return $tc;
    }

    /**
     * Returns the Tc of the registered user form with the given fields
     *
     * @param array $fields
     *
     * @return array
     */
    private static function getRegisteredUserTc(array $fields): array {
        return [
            Configuration::FORMS => [
                Forms::ACCOUNT => [
                    FormAccount::MASTER => [
                        FormMaster::REGISTERED_USER => [FormRegisteredUser::FIELDS => self::getFieldsTc(self::REGISTERED_USER_FIELDS, $fields)]
                    ]
                ]
            ]
        ];
    }

    /**
     * Returns the user types of the given part (FormWidgetFields) with their own fields: PARTICULAR alone when the form
     * has no user type tabs
     *
     * @param array $part
     *
     * @return array
     */
    private static function getByUserType(array $part): array {
        unset($part[FormWidgetFields::NO_USER_TYPE]);
        return $part === [] ? [UserType::PARTICULAR => []] : $part;
    }

    /**
     * Returns the fields of the given user type in the given part (FormWidgetFields): those of its tab and those outside
     * any tab, which a signed in customer of any type posts too; required when either requires it
     *
     * @param array $part
     * @param string $userType
     *
     * @return array
     */
    private static function getUserTypeFields(array $part, string $userType): array {
        $fields = $part[FormWidgetFields::NO_USER_TYPE] ?? [];
        foreach ($part[$userType] ?? [] as $key => $required) {
            $fields[$key] = ($fields[$key] ?? false) || $required;
        }
        return $fields;
    }

    /**
     * Returns the Tc of each of the given known fields: taken when the form has it, required as the form says
     *
     * @param string[] $known
     * @param array $fields
     *
     * @return array
     */
    private static function getFieldsTc(array $known, array $fields): array {
        $tc = [];
        foreach ($known as $key) {
            $tc[$key] = [FormField::INCLUDED => array_key_exists($key, $fields), FormField::REQUIRED => $fields[$key] ?? false];
        }
        return $tc;
    }
}
