<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * This is the 'WidgetSettingValue' class.
 * It holds the widget setting values and slot names the plugin reads from a published page (the selectable values and
 * slots of the magicfront-backend catalog, widgets/<family>/v<N>.json). A value already published is never renamed:
 * published pages carry it.
 *
 * @see \Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting
 * @see \Plugins\ComLogicommerceMagicfront\Core\Theme\FormWidgetFields
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class WidgetSettingValue extends Enum {

    public const ACCOUNT_FIELD_KEY_DATE_ADDED = 'dateAdded';

    public const ACCOUNT_FIELD_KEY_LAST_USED = 'lastUsed';

    public const ACCOUNT_FIELD_KEY_ROLE = 'role';

    public const ACCOUNT_FIELD_KEY_STATUS = 'status';

    public const ACCOUNT_FIELD_KEY_TYPE = 'type';

    public const AUDIENCE_ALWAYS = 'always';

    public const AUDIENCE_ANON = 'anon';

    public const AUDIENCE_HIDDEN = 'hidden';

    public const AUDIENCE_LOGGED = 'logged';

    public const DATA_SOURCE_CUSTOM = 'custom';

    public const FIELD_CONTEXT_ACCOUNT = 'account';

    public const FIELD_CONTEXT_ADDRESS = 'address';

    public const FIELD_CONTEXT_LOGGED = 'logged';

    public const FIELD_CONTEXT_SHIPPING = 'shipping';

    public const FIELD_CONTEXT_USER = 'user';

    public const SCREEN_KEY_CONFIRM_ORDER = 'confirmOrder';

    public const SCREEN_KEY_DENIED_ORDER = 'deniedOrder';

    public const SCREEN_KEY_PAY = '';

    public const SECTION_BILLING = 'billing';

    public const SECTION_SHIPPING = 'shipping';

    public const SECTION_USER = 'user';

    public const SLOT_CONTENT = 'content';

    public const SLOT_LOCATION = 'location';

    public const SLOT_NEWSLETTER = 'newsletter';

    public const SLOT_USER_TYPES = 'userTypes';

    public const USER_TYPE_GENERAL = 'GENERAL';
}
