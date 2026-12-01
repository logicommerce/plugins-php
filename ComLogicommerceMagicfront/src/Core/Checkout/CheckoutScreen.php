<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Checkout;

use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetTypeCollector;
use Plugins\ComLogicommerceMagicfront\Dtos\Content\PageDocument;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSetting;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSettingValue;
use SDK\Enums\RouteType;

/**
 * This is the 'CheckoutScreen' class.
 * It holds the pages of the checkout page (the one-page checkout as «Payment» and the checkoutScreen widgets) and the store
 * route each one paints.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Checkout
 */
final class CheckoutScreen {

    private const SCREEN_KEYS = [
        RouteType::CHECKOUT_CONFIRM_ORDER => WidgetSettingValue::SCREEN_KEY_CONFIRM_ORDER,
        RouteType::CHECKOUT_DENIED_ORDER => WidgetSettingValue::SCREEN_KEY_DENIED_ORDER,
    ];

    /**
     * Returns the store routes painted by a page of the checkout page other than the checkout itself.
     *
     * @return string[]
     */
    public static function getRoutes(): array {
        return array_keys(self::SCREEN_KEYS);
    }

    /**
     * Returns the screen key of the page that paints the given route.
     *
     * @param string $routeType
     *
     * @return string
     */
    public static function getRouteScreenKey(string $routeType): string {
        return self::SCREEN_KEYS[$routeType] ?? WidgetSettingValue::SCREEN_KEY_PAY;
    }

    /**
     * Returns the screen key of a checkoutScreen widget with the given settings.
     *
     * @param array $settings
     *
     * @return string
     */
    public static function getWidgetScreenKey(array $settings): string {
        return trim((string) ($settings[WidgetSetting::SCREEN_KEY] ?? WidgetSettingValue::SCREEN_KEY_PAY));
    }

    /**
     * Returns whether the given page document has the page with the given screen key with at least one block in it.
     *
     * @param PageDocument|NULL $document
     * @param string $screenKey
     *
     * @return bool
     */
    public static function isPainted(?PageDocument $document, string $screenKey): bool {
        foreach (WidgetTypeCollector::flatten($document?->widgets()?->getItems() ?? []) as $widget) {
            $settings = array_column($widget->getPropertyValues(), 'value', 'propertyId');
            if (WidgetTypeCollector::familyOf($widget->templateKey()) !== WidgetFamily::CHECKOUT_SCREEN || self::getWidgetScreenKey($settings) !== $screenKey) {
                continue;
            }
            foreach ($widget->getChildren() as $block) {
                if ($block->getSlotId() === WidgetSettingValue::SLOT_CONTENT) {
                    return true;
                }
            }
        }
        return false;
    }
}
