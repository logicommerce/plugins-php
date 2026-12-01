<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use FWK\Enums\RouteType;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Core\Services\RouteResolver;
use Plugins\ComLogicommerceMagicfront\Core\Services\WidgetToPageTransformer;
use Plugins\ComLogicommerceMagicfront\Core\Twig\PublishedChrome;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\ChromeKind;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting;
use SDK\Core\Dtos\ElementCollection;

/**
 * This is the 'CaptchaRule' class.
 * It tells whether a MagicFront form asks for the captcha, by the `captcha` setting of the published widget that sent
 * it (WIDGET_FIELD, on the page in PAGE_FIELD or the Referer, or in the published header, footer and panels), not the
 * theme. Only a widget of a family that submits that form counts: a widget not found published, of another family, or
 * without the setting saved, asks for it. A submit that names no widget asks for it when a published form of those
 * families asks for it; else the theme decides. MagicfrontTc::getCaptchaTc() writes the answer into the Tc. FWK still
 * needs the store's captcha plugin to add and check the token.
 *
 * @see CaptchaRule::getPostedWidgetAsks()
 * @see CaptchaRule::widgetAsksOn()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
abstract class CaptchaRule {

    public const WIDGET_FIELD = 'mffCaptchaWidget';

    public const PAGE_FIELD = 'mffCaptchaPage';

    private const OFF = [false, 'false', 0, '0', ''];

    /**
     * Returns whether the widget that sent the submit, of one of the given families, asks for the captcha, null when no
     * MagicFront widget sent it
     *
     * @param string[] $families
     *
     * @return bool|NULL
     */
    public static function getPostedWidgetAsks(array $families): ?bool {
        $widgetIds = RequestQuery::postedIds(self::WIDGET_FIELD);
        if ($widgetIds === []) {
            return self::anyShownFormAsks($families) ? true : null;
        }
        return self::isOn(self::getPublishedWidget($widgetIds, $families)?->getModuleSettings() ?? []);
    }

    /**
     * Returns whether a published form of the given families this visitor is shown asks for the captcha
     *
     * @param string[] $families
     *
     * @return bool
     */
    private static function anyShownFormAsks(array $families): bool {
        foreach (self::getKnownPages() as $pages) {
            foreach (WidgetLocator::all($pages) as $widget) {
                if (self::asksAsShown($widget, $families)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Returns whether the given widget is of the given families, shown to this visitor and has its captcha on
     *
     * @param PluginPage $widget
     * @param string[] $families
     *
     * @return bool
     */
    private static function asksAsShown(PluginPage $widget, array $families): bool {
        $settings = $widget->getModuleSettings();
        return in_array((string) $widget->getCustomType(), $families, true)
            && array_key_exists(WidgetSetting::CAPTCHA, $settings)
            && !WidgetLocator::isHidden($settings)
            && WidgetLocator::isShownToVisitor($settings)
            && self::isOn($settings);
    }

    /**
     * Returns the widgets of the published header, footer and panels and of the account and checkout pages
     *
     * @return array
     */
    private static function getKnownPages(): array {
        $pages = [];
        $chrome = new PublishedChrome(null);
        foreach (ChromeKind::cases() as $kind) {
            $document = $chrome->getDocument($kind);
            if ($document !== null) {
                $pages[] = WidgetToPageTransformer::transform($document->widgetsFor($kind));
            }
        }
        $properties = PluginProperties::current();
        foreach ([RouteType::ACCOUNT, RouteType::CHECKOUT] as $routeType) {
            if ($properties?->isServed($routeType)) {
                $pages[] = PluginProperties::loadPageDocument((string) SpecialPagePId::forRouteType($routeType))?->toPages();
            }
        }
        return $pages;
    }

    /**
     * Returns whether the form of the given family, painted on the page with the given pId, asks for the captcha. Used
     * by the forms the plugin answers itself (the blog comment form), whose page the server knows: the posted page and
     * the Referer are not read
     *
     * @param string $pagePId
     * @param string $family
     *
     * @return bool
     */
    public static function widgetAsksOn(string $pagePId, string $family): bool {
        $widgetIds = RequestQuery::postedIds(self::WIDGET_FIELD);
        if ($widgetIds === []) {
            return true;
        }
        return self::asksIn(PluginProperties::loadPageDocument($pagePId)?->toPages(), $widgetIds, [$family]);
    }

    /**
     * Returns whether the first of the given widgets found among the given ones, of one of the given families, asks for
     * the captcha: it does unless found with its captcha off
     *
     * @param ElementCollection|NULL $pages
     * @param string[] $widgetIds
     * @param string[] $families
     *
     * @return bool
     */
    public static function asksIn(?ElementCollection $pages, array $widgetIds, array $families): bool {
        return self::isOn(WidgetLocator::findShown($pages, $widgetIds, $families)?->getModuleSettings() ?? []);
    }

    /**
     * Returns whether the widget with the given settings asks for the captcha: on unless saved switched off
     *
     * @param array $settings
     *
     * @return bool
     */
    public static function isOn(array $settings): bool {
        if (!array_key_exists(WidgetSetting::CAPTCHA, $settings)) {
            return true;
        }
        return !in_array($settings[WidgetSetting::CAPTCHA], self::OFF, true);
    }

    /**
     * Returns the first of the given widgets, of one of the given families, found published: on the page the form was
     * painted on, else in the published header, footer and panels
     *
     * @param string[] $widgetIds
     * @param string[] $families
     *
     * @return PluginPage|NULL
     */
    private static function getPublishedWidget(array $widgetIds, array $families): ?PluginPage {
        $pagePId = RequestQuery::postedValue(self::PAGE_FIELD, RequestQuery::matching('/^[A-Za-z0-9_.-]{1,128}$/')) ?? RouteResolver::refererPagePId();
        $widget = $pagePId === '' ? null : WidgetLocator::findShown(PluginProperties::loadPageDocument($pagePId)?->toPages(), $widgetIds, $families);
        if ($widget !== null) {
            return $widget;
        }
        $chrome = new PublishedChrome(null);
        foreach (ChromeKind::cases() as $kind) {
            $document = $chrome->getDocument($kind);
            $widget = $document === null ? null : WidgetLocator::findShown(WidgetToPageTransformer::transform($document->widgetsFor($kind)), $widgetIds, $families);
            if ($widget !== null) {
                return $widget;
            }
        }
        return null;
    }

}
