<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * This is the 'WidgetSetting' class.
 * It holds the names of the widget settings the plugin reads from a published page (the property ids of the
 * magicfront-backend catalog, widgets/<family>/v<N>.json). The switch settings of the older form widgets are built
 * from a prefix, the user type or field, and a suffix: ut_<userType>_included, f_<userType>_<field>_included,
 * af_<field>_required. A name already published is never renamed: published pages carry it.
 *
 * @see \Plugins\ComLogicommerceMagicfront\Core\Theme\FormWidgetFields
 * @see \Plugins\ComLogicommerceMagicfront\Core\Theme\CaptchaRule
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class WidgetSetting extends Enum {

    public const ACCOUNT_FIELD_KEY = 'accountFieldKey';

    public const ADDRESS_FIELD_KEY = 'addressFieldKey';

    public const AUDIENCE = 'audience';

    public const CAPTCHA = 'captcha';

    public const DATA_SOURCE = 'dataSource';

    public const FIELD_CONTEXT = 'fieldContext';

    public const FIELD_KEY = 'fieldKey';

    public const LOGGED_FIELD_KEY = 'loggedFieldKey';

    public const READONLY = 'readonly';

    public const REQUIRED = 'required';

    public const SCREEN_KEY = 'screenKey';

    public const SECTION = 'section';

    public const SHIPPING_FIELD_KEY = 'shippingFieldKey';

    public const SHOW_FOR_AGENT = 'showForAgent';

    public const SHOW_FOR_COMPANY = 'showForCompany';

    public const SHOW_FOR_COMPANY_DIVISION = 'showForCompanyDivision';

    public const SHOW_FOR_FREELANCE = 'showForFreelance';

    public const SHOW_FOR_GENERAL = 'showForGeneral';

    public const SHOW_FOR_INDIVIDUAL = 'showForIndividual';

    public const USER_TYPE = 'userType';

    public const SWITCH_ACCOUNT_FIELD = 'af_';

    public const SWITCH_REGISTERED_USER_FIELD = 'ruf_';

    public const SWITCH_USER_TYPE = 'ut_';

    public const SWITCH_USER_TYPE_FIELD = 'f_';

    public const SWITCH_SEPARATOR = '_';

    public const SWITCH_INCLUDED = '_included';

    public const SWITCH_REQUIRED = '_required';
}
