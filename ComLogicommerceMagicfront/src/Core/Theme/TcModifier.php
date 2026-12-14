<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use FWK\Core\Theme\Dtos\Commerce;
use FWK\Core\Theme\Dtos\Configuration;
use FWK\Core\Theme\PluginTcModifier;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\CheckoutRoute;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use SDK\Core\Dtos\ElementCollection;

/**
 * This is the 'TcModifier' class.
 * It adjusts the commerce theme configuration (Tc) on the routes PluginProperties::getTcOverridePages() lists.
 * The MagicFront forms are composed of widgets, and the widgets decide which fields they show and which they require,
 * not the store's theme. So the submit of each form merges into the Tc what MagicfrontTc says for its route, read from
 * the published widget of that form (FormWidgetFields). The server picks the form; the posted widget id only says
 * which one when the page has several. The contact form, which can sit on any page, is the published widget its submit
 * names (getPostedFormTc()). Otherwise, and in the rest of the Tc, the theme decides.
 * While mff_CHECKOUT is published every checkout route runs as the commerce's one step checkout does. The captcha of
 * each form is the widget's that sent it (CaptchaRule, MagicfrontTc::getCaptchaTc()).
 *
 * @see TcModifier::modify()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
class TcModifier implements PluginTcModifier {

    /**
     * Returns the given theme configuration adjusted for the given route
     *
     * @param array $configurationData
     * @param string $routeType
     *
     * @return array
     */
    public function modify(array $configurationData, string $routeType): array {
        $tc = self::getServedTc($routeType) ?: self::getPostedFormTc($routeType);
        if ($tc !== []) {
            $configurationData = array_replace_recursive($configurationData, $tc);
        }
        if (self::isOneStepCheckout($routeType)) {
            $configurationData[Configuration::COMMERCE][Commerce::USE_ONE_STEP_CHECKOUT] = true;
        }
        $captchaTc = self::getCaptchaTc($routeType);
        if ($captchaTc !== []) {
            $configurationData = array_replace_recursive($configurationData, $captchaTc);
        }
        return $configurationData;
    }

    /**
     * Returns the captcha Tc of the given route as the MagicFront widget that sent the submit says, empty when the
     * route is no form LogiCommerce protects or no MagicFront widget sent it
     *
     * @param string $routeType
     *
     * @return array
     */
    private static function getCaptchaTc(string $routeType): array {
        $families = MagicfrontTc::getCaptchaFamilies($routeType);
        if ($families === []) {
            return [];
        }
        $captcha = CaptchaRule::getPostedWidgetAsks($families);
        return $captcha === null ? [] : MagicfrontTc::getCaptchaTc($routeType, $captcha);
    }

    /**
     * Returns the Tc of the form of the given route that can sit on any page (the contact form), read from the published
     * widget the submit names; empty when the route has no such form or no MagicFront widget sent it
     *
     * @param string $routeType
     *
     * @return array
     */
    private static function getPostedFormTc(string $routeType): array {
        $families = MagicfrontTc::getPostedFormFamilies($routeType);
        if ($families === []) {
            return [];
        }
        $form = PostedWidget::find(RequestQuery::postedIds(MagicfrontTc::FORM_WIDGET_FIELD), $families);
        return $form === null ? [] : MagicfrontTc::getRouteTc($routeType, ContactFormFields::getFields($form));
    }

    /**
     * Returns the Tc of the MagicFront form of the given route, read from its published widget
     *
     * @param string $routeType
     *
     * @return array
     */
    private static function getServedTc(string $routeType): array {
        $pages = MagicfrontTc::getRoutePages($routeType);
        $servedPages = self::getServedPages($pages);
        if ($servedPages === []) {
            return [];
        }
        $servesRoute = count($servedPages) === count($pages);
        $forms = self::getForms($routeType, $servedPages);
        $form = self::getPostedForm($forms) ?? ($servesRoute && count($forms) === 1 ? $forms[0] : null);
        if ($form !== null) {
            return MagicfrontTc::getRouteTc($routeType, FormWidgetFields::getWidgetFields($form));
        }
        return $servesRoute ? MagicfrontTc::getClosedRouteTc($routeType) : [];
    }

    /**
     * Returns the given pages MagicFront serves
     *
     * @param string[] $pages
     *
     * @return string[]
     */
    private static function getServedPages(array $pages): array {
        $properties = PluginProperties::current();
        if ($properties === null) {
            return [];
        }
        return array_values(array_filter($pages, static fn(string $page): bool => $properties->isServed($page)));
    }

    /**
     * Returns the forms of the given route the given pages show this visitor
     *
     * @param string $routeType
     * @param string[] $pages
     *
     * @return PluginPage[]
     */
    private static function getForms(string $routeType, array $pages): array {
        $forms = [];
        foreach ($pages as $page) {
            $widgets = self::getPublishedWidgets((string) SpecialPagePId::forRouteType($page));
            $forms = array_merge($forms, WidgetLocator::findShownForms($widgets, MagicfrontTc::getRouteFamilies($routeType)));
        }
        return $forms;
    }

    /**
     * Returns the one of the given forms that holds a widget the submit posts the id of
     *
     * @param PluginPage[] $forms
     *
     * @return PluginPage|NULL
     */
    private static function getPostedForm(array $forms): ?PluginPage {
        $widgetIds = RequestQuery::postedIds(MagicfrontTc::FORM_WIDGET_FIELD);
        foreach ($forms as $form) {
            foreach ($widgetIds as $widgetId) {
                if (WidgetLocator::findById(new ElementCollection(['items' => [$form]]), $widgetId) !== null) {
                    return $form;
                }
            }
        }
        return null;
    }

    /**
     * Returns whether the given route runs as the one step checkout: a checkout route while mff_CHECKOUT is published
     *
     * @param string $routeType
     *
     * @return bool
     */
    private static function isOneStepCheckout(string $routeType): bool {
        if (!in_array($routeType, CheckoutRoute::oneStepRoutes(), true)) {
            return false;
        }
        return self::isPublished(SpecialPagePId::CHECKOUT);
    }

    /**
     * Returns whether the special page with the given pId is published with widgets
     *
     * @param string $pId
     *
     * @return bool
     */
    private static function isPublished(string $pId): bool {
        return (self::getPublishedWidgets($pId)?->getItems() ?? []) !== [];
    }

    /**
     * Returns the widgets of the published special page with the given pId
     *
     * @param string $pId
     *
     * @return ElementCollection|NULL
     */
    private static function getPublishedWidgets(string $pId): ?ElementCollection {
        return PluginProperties::loadPageDocument($pId)?->toPages();
    }
}
