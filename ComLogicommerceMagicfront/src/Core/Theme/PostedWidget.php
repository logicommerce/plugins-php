<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Theme;

use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Core\Services\RouteResolver;
use Plugins\ComLogicommerceMagicfront\Core\Services\WidgetToPageTransformer;
use Plugins\ComLogicommerceMagicfront\Core\Twig\PublishedChrome;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\ChromeKind;

/**
 * This is the 'PostedWidget' class.
 * It finds the published widget that sent a submit from any page: one of the posted widget ids, of one of the given
 * families, shown to this visitor on the page the form was painted on (PAGE_FIELD, else the Referer), else in the
 * published header, footer and panels. The captcha of a form (CaptchaRule) and the fields of the contact form
 * (ContactFormFields) read that widget.
 *
 * @see PostedWidget::find()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Theme
 */
abstract class PostedWidget {

    public const PAGE_FIELD = 'mffCaptchaPage';

    /**
     * Returns the first of the given widgets, of one of the given families, found published: on the page the form was
     * painted on, else in the published header, footer and panels; null when none is
     *
     * @param string[] $widgetIds
     * @param string[] $families
     *
     * @return PluginPage|NULL
     */
    public static function find(array $widgetIds, array $families): ?PluginPage {
        if ($widgetIds === []) {
            return null;
        }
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
