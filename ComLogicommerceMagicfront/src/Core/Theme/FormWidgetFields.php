<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use FWK\Core\Theme\Dtos\FormFieldsSetUser;
use FWK\Core\Theme\Dtos\FormRegisteredUserFields;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSettingValue;
use SDK\Enums\UserType;

/**
 * This is the 'FormWidgetFields' class.
 * It finds, on a published page, the MagicFront form widget that sent a submit, and reads the fields its form posts
 * and whether it requires each one, as [part][userType][field] => required: the USER and BILLING parts by the user
 * type of their tab, the fields outside any tab and the other parts under NO_USER_TYPE. As the fields name themselves
 * when painted, the user type is the closest tab's and the part the closest section's (a tab or a checkoutFormFields
 * block), whatever the field context. A user type is in its part when the form has its tab. A field the form shows to
 * some account types only (its showFor* settings) is never required, nor one whose audience, or one of its containers'
 * inside the form, hides it from the visitor that sent the submit (anon when signed in, logged when not). What the
 * store does not paint is not read: a hidden widget and what it holds, a GENERAL tab
 * (checkoutUserTypes skips it) and a read only field (painted disabled).
 *
 * @see WidgetLocator::findShown()
 * @see FormWidgetFields::getWidgetFields()
 * @see MagicfrontTc::getRouteTc()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
abstract class FormWidgetFields {

    public const USER = 'user';

    public const BILLING = 'billing';

    public const SHIPPING = 'shipping';

    public const ACCOUNT = 'account';

    public const REGISTERED_USER = 'registeredUser';

    public const NO_USER_TYPE = '';

    public const USER_TYPES = [UserType::PARTICULAR, UserType::BUSINESS, UserType::FREELANCE];

    private const ON = [true, 'true', 1, '1'];

    private const PROFILE_FIELDS = [
        FormRegisteredUserFields::BIRTHDAY => false,
        FormRegisteredUserFields::FIRST_NAME => false,
        FormRegisteredUserFields::GENDER => false,
        FormRegisteredUserFields::LAST_NAME => false,
        FormRegisteredUserFields::REGISTERED_USER_EMAIL => false,
        FormRegisteredUserFields::REGISTERED_USER_P_ID => false,
        FormRegisteredUserFields::REGISTERED_USER_USERNAME => false
    ];

    private const SHOW_FOR = [
        WidgetSetting::SHOW_FOR_AGENT,
        WidgetSetting::SHOW_FOR_COMPANY,
        WidgetSetting::SHOW_FOR_COMPANY_DIVISION,
        WidgetSetting::SHOW_FOR_FREELANCE,
        WidgetSetting::SHOW_FOR_GENERAL,
        WidgetSetting::SHOW_FOR_INDIVIDUAL
    ];

    private const KEY_BY_FIELD_CONTEXT = [
        WidgetSettingValue::FIELD_CONTEXT_ACCOUNT => WidgetSetting::ACCOUNT_FIELD_KEY,
        WidgetSettingValue::FIELD_CONTEXT_ADDRESS => WidgetSetting::ADDRESS_FIELD_KEY,
        WidgetSettingValue::FIELD_CONTEXT_LOGGED => WidgetSetting::LOGGED_FIELD_KEY,
        WidgetSettingValue::FIELD_CONTEXT_SHIPPING => WidgetSetting::SHIPPING_FIELD_KEY,
        WidgetSettingValue::FIELD_CONTEXT_USER => WidgetSetting::FIELD_KEY
    ];

    private const READ_ONLY_ACCOUNT_KEYS = [
        WidgetSettingValue::ACCOUNT_FIELD_KEY_DATE_ADDED,
        WidgetSettingValue::ACCOUNT_FIELD_KEY_LAST_USED,
        WidgetSettingValue::ACCOUNT_FIELD_KEY_ROLE,
        WidgetSettingValue::ACCOUNT_FIELD_KEY_STATUS,
        WidgetSettingValue::ACCOUNT_FIELD_KEY_TYPE
    ];

    /** The versions whose template paints its content slot instead of its own fields only when it holds one of these. */
    private const COMPOSED_BY_CONTENT = [
        'accountRegister@1' => [
            WidgetFamily::CHECKOUT_USER_TYPES,
            WidgetFamily::CHECKOUT_FORM_FIELD,
            WidgetFamily::CHECKOUT_GENDER_FIELD,
            WidgetFamily::CHECKOUT_CUSTOM_TAGS,
            WidgetFamily::CHECKOUT_NEWSLETTER_CHECK,
            WidgetFamily::CHECKOUT_ACCOUNT_CREATION,
            WidgetFamily::LOCATION
        ],
        'accountEdit@1' => [WidgetFamily::CHECKOUT_FORM_FIELD, WidgetFamily::CHECKOUT_GENDER_FIELD, WidgetFamily::CHECKOUT_NEWSLETTER_CHECK]
    ];

    /** The versions whose template always paints its own fields. */
    private const NEVER_COMPOSED = ['accountRegister@2', 'accountEdit@2', 'registeredUserProfile@1', 'registeredUserProfile@2'];

    private const FORM = 'form';

    private const SECTION = 'section';

    private const USER_TYPE = 'userType';

    private const SHOWN = 'shown';

    /**
     * Returns the fields of the form the given widget is: the field widgets inside it, or its switches and the widgets
     * outside its content slot when it paints its own fields (accountRegister and accountEdit not composed, isComposed())
     *
     * @param Page $widget
     *
     * @return array
     */
    public static function getWidgetFields(Page $widget): array {
        $family = (string) $widget->getCustomType();
        $settings = $widget->getModuleSettings();
        $composed = self::isComposed($widget);
        $form = $family === WidgetFamily::ACCOUNT_EDIT ? self::REGISTERED_USER : self::USER;
        $context = self::getContext($form, WidgetSettingValue::SECTION_USER);
        if ($composed && $family === WidgetFamily::ACCOUNT_REGISTER && self::hasSwitches($settings, WidgetSetting::SWITCH_USER_TYPE)) {
            $context[self::USER_TYPE] = self::getLooseUserType($settings);
        }
        $own = array_values(array_filter(
            $widget->getSubpages(),
            static fn($node): bool => $node instanceof Page && $node->getSlotId() !== WidgetSettingValue::SLOT_CONTENT
        ));
        if (!$composed && $family === WidgetFamily::ACCOUNT_REGISTER && self::hasSwitches($settings, WidgetSetting::SWITCH_USER_TYPE)) {
            return self::getFields($own, $context, self::getRegisterSwitches($settings));
        }
        if (!$composed && $family === WidgetFamily::ACCOUNT_EDIT && self::hasSwitches($settings, WidgetSetting::SWITCH_ACCOUNT_FIELD)) {
            return self::getFields($own, $context, [
                self::ACCOUNT => [self::NO_USER_TYPE => self::getSwitches($settings, WidgetSetting::SWITCH_ACCOUNT_FIELD)],
                self::REGISTERED_USER => [self::NO_USER_TYPE => self::getSwitches($settings, WidgetSetting::SWITCH_REGISTERED_USER_FIELD)]
            ]);
        }
        if ($family === WidgetFamily::ADDRESS_SECTION) {
            return self::getAddressFields($widget);
        }
        if ($family === WidgetFamily::REGISTERED_USER_PROFILE) {
            return self::getProfileFields($widget);
        }
        return self::getFields($widget->getSubpages(), $context, []);
    }

    /**
     * Returns whether the given form paints the widgets inside it instead of its own fields, by the rule of its version's
     * template: COMPOSED_BY_CONTENT with one of its families in the content slot, never NEVER_COMPOSED, else with
     * anything in the content slot
     *
     * @param Page $widget
     *
     * @return bool
     */
    private static function isComposed(Page $widget): bool {
        $version = $widget->getTemplateKey();
        if (in_array($version, self::NEVER_COMPOSED, true)) {
            return false;
        }
        $content = self::getSlotChildren($widget, WidgetSettingValue::SLOT_CONTENT);
        return isset(self::COMPOSED_BY_CONTENT[$version]) ? self::holdsAny($content, self::COMPOSED_BY_CONTENT[$version]) : $content !== [];
    }

    /**
     * Returns whether a widget of the given families is among the given widgets or inside them
     *
     * @param array $nodes
     * @param string[] $families
     *
     * @return bool
     */
    private static function holdsAny(array $nodes, array $families): bool {
        foreach ($nodes as $node) {
            if ($node instanceof Page && (in_array((string) $node->getCustomType(), $families, true) || self::holdsAny($node->getSubpages(), $families))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the user type a field outside any tab of a register posts as: the first one its settings include, as its
     * template prefixes it, else PARTICULAR
     *
     * @param array $settings
     *
     * @return string
     */
    private static function getLooseUserType(array $settings): string {
        foreach (self::USER_TYPES as $userType) {
            if (self::isOn($settings, WidgetSetting::SWITCH_USER_TYPE . $userType . WidgetSetting::SWITCH_INCLUDED)) {
                return $userType;
            }
        }
        return UserType::PARTICULAR;
    }

    /**
     * Returns the fields of the composed modal of the given addressSection (its content, userTypes and location slots),
     * with its section always there; empty when the modal is the widget's own (nothing in its content or userTypes slot)
     *
     * @param Page $addressSection
     *
     * @return array
     */
    private static function getAddressFields(Page $addressSection): array {
        if (self::getSlotChildren($addressSection, WidgetSettingValue::SLOT_CONTENT, WidgetSettingValue::SLOT_USER_TYPES) === []) {
            return [];
        }
        $content = self::getSlotChildren($addressSection, WidgetSettingValue::SLOT_CONTENT, WidgetSettingValue::SLOT_USER_TYPES, WidgetSettingValue::SLOT_LOCATION);
        $section = WidgetSettingValue::SECTION_BILLING;
        $part = self::BILLING;
        if (($addressSection->getModuleSettings()[WidgetSetting::SECTION] ?? null) === WidgetSettingValue::SECTION_SHIPPING) {
            $section = WidgetSettingValue::SECTION_SHIPPING;
            $part = self::SHIPPING;
        }
        return self::getFields($content, self::getContext(self::USER, $section), [$part => []]);
    }

    /**
     * Returns the fields of the given registeredUserProfile: those of its newsletter slot, and those of its content slot
     * when its version paints them (a versioned one not in NEVER_COMPOSED), else the ones its own form paints
     *
     * @param Page $profile
     *
     * @return array
     */
    private static function getProfileFields(Page $profile): array {
        $version = $profile->getTemplateKey();
        $content = str_contains($version, '@') && !in_array($version, self::NEVER_COMPOSED, true) ? self::getSlotChildren($profile, WidgetSettingValue::SLOT_CONTENT) : [];
        $newsletter = self::getSlotChildren($profile, WidgetSettingValue::SLOT_NEWSLETTER);
        $fields = self::getFields([...$content, ...$newsletter], self::getContext(self::REGISTERED_USER, WidgetSettingValue::SECTION_USER), []);
        if ($content === []) {
            $fields[self::REGISTERED_USER][self::NO_USER_TYPE] = ($fields[self::REGISTERED_USER][self::NO_USER_TYPE] ?? []) + self::PROFILE_FIELDS;
        }
        return $fields;
    }

    /**
     * Returns the children of the given widget in the given slots
     *
     * @param Page $widget
     * @param string ...$slotIds
     *
     * @return Page[]
     */
    private static function getSlotChildren(Page $widget, string ...$slotIds): array {
        return array_values(array_filter(
            $widget->getSubpages(),
            static fn($node): bool => $node instanceof Page && in_array($node->getSlotId(), $slotIds, true)
        ));
    }

    /**
     * Returns the given fields with the fields of the given widgets and the widgets inside them
     *
     * @param array $nodes
     * @param array $context
     * @param array $fields
     *
     * @return array
     */
    private static function getFields(array $nodes, array $context, array $fields): array {
        foreach ($nodes as $node) {
            if (!$node instanceof Page) {
                continue;
            }
            $family = (string) $node->getCustomType();
            $settings = $node->getModuleSettings();
            if ($family === WidgetFamily::ADDRESS_SECTION || WidgetLocator::isHidden($settings)) {
                continue;
            }
            $nodeContext = self::getNodeContext($context, $settings);
            if (isset($settings[WidgetSetting::USER_TYPE])) {
                [$part, $userType] = self::getSectionPart($nodeContext);
                $fields[$part][$userType] ??= [];
            }
            $fields = self::getNodeFields($family, $settings, $nodeContext, $fields);
            $fields = self::getFields($node->getSubpages(), $nodeContext, $fields);
        }
        return $fields;
    }

    /**
     * Returns the given fields with the field the given widget posts
     *
     * @param string $family
     * @param array $settings
     * @param array $context
     * @param array $fields
     *
     * @return array
     */
    private static function getNodeFields(string $family, array $settings, array $context, array $fields): array {
        $part = self::getSectionPart($context);
        $form = $context[self::FORM] === self::REGISTERED_USER ? [self::REGISTERED_USER, self::NO_USER_TYPE] : $part;
        return match ($family) {
            WidgetFamily::CHECKOUT_FORM_FIELD => self::getFormField($settings, $context, $fields),
            WidgetFamily::CHECKOUT_GENDER_FIELD => self::withField($fields, $form, FormFieldsSetUser::GENDER, $context[self::SHOWN] && self::isOn($settings, WidgetSetting::REQUIRED)),
            WidgetFamily::CHECKOUT_NEWSLETTER_CHECK => self::withField($fields, $form, FormFieldsSetUser::SUBSCRIBED, false),
            WidgetFamily::CHECKOUT_CUSTOM_TAGS => self::withField($fields, $part, FormFieldsSetUser::CUSTOM_TAGS, false),
            WidgetFamily::CHECKOUT_ACCOUNT_CREATION => self::withField(self::withField($fields, $part, FormFieldsSetUser::PASSWORD, false), $part, FormFieldsSetUser::PASSWORD_RETYPE, false),
            WidgetFamily::CHECKOUT_SHIPPING_TOGGLE => self::withField($fields, $part, FormFieldsSetUser::USE_SHIPPING_ADDRESS, false),
            WidgetFamily::LOCATION => self::withField($fields, $part, FormFieldsSetUser::LOCATION, false),
            default => $fields
        };
    }

    /**
     * Returns the given fields with the field the given checkoutFormField posts: the key of its field context, or the
     * user custom tags for a custom one. A read only field posts nothing (it is painted disabled), and the account type,
     * status, dates and role are always read only
     *
     * @param array $settings
     * @param array $context
     * @param array $fields
     *
     * @return array
     */
    private static function getFormField(array $settings, array $context, array $fields): array {
        $fieldContext = (string) ($settings[WidgetSetting::FIELD_CONTEXT] ?? WidgetSettingValue::FIELD_CONTEXT_USER);
        $settingName = self::KEY_BY_FIELD_CONTEXT[$fieldContext] ?? null;
        if ($settingName === null || self::isOn($settings, WidgetSetting::READONLY)) {
            return $fields;
        }
        if (($settings[WidgetSetting::DATA_SOURCE] ?? null) === WidgetSettingValue::DATA_SOURCE_CUSTOM && $fieldContext !== WidgetSettingValue::FIELD_CONTEXT_ADDRESS) {
            if ($context[self::FORM] === self::REGISTERED_USER) {
                return $fields;
            }
            return self::withField($fields, [self::USER, $context[self::USER_TYPE]], FormFieldsSetUser::CUSTOM_TAGS, false);
        }
        $key = $settings[$settingName] ?? null;
        if (!is_string($key) || ($fieldContext === WidgetSettingValue::FIELD_CONTEXT_ACCOUNT && in_array($key, self::READ_ONLY_ACCOUNT_KEYS, true))) {
            return $fields;
        }
        $required = $context[self::SHOWN] && self::isShownToEveryAccount($settings) && self::isOn($settings, WidgetSetting::REQUIRED);
        return self::withField($fields, self::getFormFieldPart($fieldContext, $key, $context), $key, $required);
    }

    /**
     * Returns the part, and its user type, a checkoutFormField of the given field context and key posts to: an account
     * field its own, any other the section it sits in
     *
     * @param string $fieldContext
     * @param string $key
     * @param array $context
     *
     * @return array
     */
    private static function getFormFieldPart(string $fieldContext, string $key, array $context): array {
        if ($fieldContext === WidgetSettingValue::FIELD_CONTEXT_ACCOUNT) {
            return [in_array($key, MagicfrontTc::ACCOUNT_FIELDS, true) ? self::ACCOUNT : self::REGISTERED_USER, self::NO_USER_TYPE];
        }
        return self::getSectionPart($context);
    }

    /**
     * Returns the part, and its user type, the fields of the given context post to: the closest section
     *
     * @param array $context
     *
     * @return array
     */
    private static function getSectionPart(array $context): array {
        if ($context[self::SECTION] === WidgetSettingValue::SECTION_SHIPPING) {
            return [self::SHIPPING, self::NO_USER_TYPE];
        }
        if ($context[self::SECTION] === WidgetSettingValue::SECTION_BILLING) {
            return [self::BILLING, $context[self::USER_TYPE]];
        }
        return [self::USER, $context[self::USER_TYPE]];
    }

    /**
     * Returns the context of the widgets inside the given one: the user type of a tab, the section of a tab or block,
     * and whether every visitor of the form sees them
     *
     * @param array $context
     * @param array $settings
     *
     * @return array
     */
    private static function getNodeContext(array $context, array $settings): array {
        $context[self::SHOWN] = $context[self::SHOWN] && WidgetLocator::isShownToVisitor($settings);
        if (isset($settings[WidgetSetting::USER_TYPE])) {
            $context[self::USER_TYPE] = (string) $settings[WidgetSetting::USER_TYPE];
        }
        if (isset($settings[WidgetSetting::SECTION])) {
            $context[self::SECTION] = (string) $settings[WidgetSetting::SECTION];
        }
        return $context;
    }

    /**
     * Returns the context a form of the given part and section starts with
     *
     * @param string $form
     * @param string $section
     *
     * @return array
     */
    private static function getContext(string $form, string $section): array {
        return [self::FORM => $form, self::SECTION => $section, self::USER_TYPE => self::NO_USER_TYPE, self::SHOWN => true];
    }

    /**
     * Returns the fields of the switches of an accountRegister of the first versions: the user types it includes, and
     * of each one the fields it includes
     *
     * @param array $settings
     *
     * @return array
     */
    private static function getRegisterSwitches(array $settings): array {
        $fields = [self::USER => []];
        foreach (self::USER_TYPES as $userType) {
            if (self::isOn($settings, WidgetSetting::SWITCH_USER_TYPE . $userType . WidgetSetting::SWITCH_INCLUDED)) {
                $fields[self::USER][$userType] = self::getSwitches($settings, WidgetSetting::SWITCH_USER_TYPE_FIELD . $userType . WidgetSetting::SWITCH_SEPARATOR);
            }
        }
        return $fields;
    }

    /**
     * Returns the fields the switches with the given prefix include, and whether each one is required
     *
     * @param array $settings
     * @param string $prefix
     *
     * @return array
     */
    private static function getSwitches(array $settings, string $prefix): array {
        $fields = [];
        foreach (array_keys($settings) as $name) {
            $name = (string) $name;
            if (!str_starts_with($name, $prefix) || !str_ends_with($name, WidgetSetting::SWITCH_INCLUDED) || !self::isOn($settings, $name)) {
                continue;
            }
            $key = substr($name, strlen($prefix), -strlen(WidgetSetting::SWITCH_INCLUDED));
            $fields[$key] = self::isOn($settings, $prefix . $key . WidgetSetting::SWITCH_REQUIRED);
        }
        return $fields;
    }

    /**
     * Returns whether the given settings have switches with the given prefix
     *
     * @param array $settings
     * @param string $prefix
     *
     * @return bool
     */
    private static function hasSwitches(array $settings, string $prefix): bool {
        foreach (array_keys($settings) as $name) {
            if (str_starts_with((string) $name, $prefix)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Returns the given fields with the given field in the given part, required when any widget posting it requires it
     *
     * @param array $fields
     * @param array $part
     * @param string $key
     * @param bool $required
     *
     * @return array
     */
    private static function withField(array $fields, array $part, string $key, bool $required): array {
        [$name, $userType] = $part;
        $fields[$name][$userType][$key] = ($fields[$name][$userType][$key] ?? false) || $required;
        return $fields;
    }

    /**
     * Returns whether the given checkoutFormField shows to every account type
     *
     * @param array $settings
     *
     * @return bool
     */
    private static function isShownToEveryAccount(array $settings): bool {
        foreach (self::SHOW_FOR as $name) {
            if (array_key_exists($name, $settings) && !self::isOn($settings, $name)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Returns whether the given setting is switched on
     *
     * @param array $settings
     * @param string $name
     *
     * @return bool
     */
    private static function isOn(array $settings, string $name): bool {
        return in_array($settings[$name] ?? null, self::ON, true);
    }
}
