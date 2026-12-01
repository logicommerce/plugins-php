<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSettingValue;
use SDK\Core\Dtos\ElementCollection;

/**
 * Locates a placed widget inside a page blob's tree. Generic replacement for the per-widget locators:
 * the full-page render ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataProvider})
 * resolves by custom type, the {@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\WidgetContentHandler}
 * AJAX endpoint resolves by exact widget id, so both walk the same tree the same way.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
class WidgetLocator {

    /** The placed instance whose draft/real id equals $widgetId, or null. */
    public static function findById(?ElementCollection $pages, string $widgetId): ?PluginPage {
        if ($widgetId === '') {
            return null;
        }
        return self::walk($pages, static fn(PluginPage $page): bool => (string) ($page->getDraftId() ?: $page->getId()) === $widgetId);
    }

    /** The first placed instance of the given custom type, or null. */
    public static function findByType(?ElementCollection $pages, string $customType): ?PluginPage {
        return self::walk($pages, static fn(PluginPage $page): bool => $page->getCustomType() === $customType);
    }

    /**
     * Returns the first of the given widgets, of one of the given families, found among the given ones and the widgets
     * inside them, leaving out the hidden ones and what they hold (the store does not paint them) and those the visitor
     * is not shown (isShownToVisitor()). A posted widget id is matched to the draft id only
     *
     * @param ElementCollection|NULL $pages
     * @param string[] $widgetIds
     * @param string[] $families
     *
     * @return PluginPage|NULL
     */
    public static function findShown(?ElementCollection $pages, array $widgetIds, array $families): ?PluginPage {
        foreach ($widgetIds as $widgetId) {
            $widget = self::findShownById($pages?->getItems() ?? [], $widgetId);
            if ($widget !== null && in_array((string) $widget->getCustomType(), $families, true)) {
                return $widget;
            }
        }
        return null;
    }

    /**
     * Returns whether the widget with the given settings is not painted by the store: hidden, or a GENERAL tab
     *
     * @param array $settings
     *
     * @return bool
     */
    public static function isHidden(array $settings): bool {
        return ($settings[WidgetSetting::AUDIENCE] ?? null) === WidgetSettingValue::AUDIENCE_HIDDEN
            || ($settings[WidgetSetting::USER_TYPE] ?? null) === WidgetSettingValue::USER_TYPE_GENERAL;
    }

    /**
     * Returns the outermost shown widgets of the given families
     *
     * @param ElementCollection|NULL $pages
     * @param string[] $families
     *
     * @return PluginPage[]
     */
    public static function findShownForms(?ElementCollection $pages, array $families): array {
        $forms = [];
        $stack = $pages?->getItems() ?? [];
        while ($stack !== []) {
            $widget = array_shift($stack);
            if (!$widget instanceof PluginPage || self::isHidden($widget->getModuleSettings()) || !self::isShownToVisitor($widget->getModuleSettings())) {
                continue;
            }
            if (in_array((string) $widget->getCustomType(), $families, true)) {
                $forms[] = $widget;
                continue;
            }
            $stack = array_merge($stack, $widget->getSubpages() ?? []);
        }
        return $forms;
    }

    /**
     * Returns whether the widget audience includes the visitor of this request
     *
     * @param array $settings
     *
     * @return bool
     */
    public static function isShownToVisitor(array $settings): bool {
        return match ($settings[WidgetSetting::AUDIENCE] ?? WidgetSettingValue::AUDIENCE_ALWAYS) {
            WidgetSettingValue::AUDIENCE_ANON => !VisitorSession::signedIn(),
            WidgetSettingValue::AUDIENCE_LOGGED => VisitorSession::signedIn(),
            default => true
        };
    }

    /** @return PluginPage[] every placed instance in $pages, parents before their children. */
    public static function all(?ElementCollection $pages): array {
        $all = [];
        $stack = $pages?->getItems() ?? [];
        while ($stack !== []) {
            $page = array_shift($stack);
            if (!$page instanceof PluginPage) {
                continue;
            }
            $all[] = $page;
            $stack = array_merge($stack, $page->getSubpages() ?? []);
        }
        return $all;
    }

    /**
     * Returns the shown widget with the given draft id among the given widgets and the widgets inside them
     *
     * @param array $widgets
     * @param string $widgetId
     *
     * @return PluginPage|NULL
     */
    private static function findShownById(array $widgets, string $widgetId): ?PluginPage {
        foreach ($widgets as $widget) {
            if (!$widget instanceof PluginPage || self::isHidden($widget->getModuleSettings()) || !self::isShownToVisitor($widget->getModuleSettings())) {
                continue;
            }
            if ($widget->getDraftId() === $widgetId) {
                return $widget;
            }
            $found = self::findShownById($widget->getSubpages() ?? [], $widgetId);
            if ($found !== null) {
                return $found;
            }
        }
        return null;
    }

    /** @param callable(PluginPage): bool $matches */
    private static function walk(?ElementCollection $pages, callable $matches): ?PluginPage {
        if ($pages === null) {
            return null;
        }
        $stack = $pages->getItems();
        while ($stack !== []) {
            $page = array_shift($stack);
            if (!$page instanceof PluginPage) {
                continue;
            }
            if ($matches($page)) {
                return $page;
            }
            $sub = $page->getSubpages();
            if (!empty($sub)) {
                $stack = array_merge($stack, $sub);
            }
        }
        return null;
    }
}
