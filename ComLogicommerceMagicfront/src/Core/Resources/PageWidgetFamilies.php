<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetInstance;

/**
 * Which widget families the page being painted carries (#4347, #6972).
 *
 * What a widget shows or does is the widget's setting, never the store theme's configuration (NoThemeConfigurationTest).
 * Some decisions the plugin took from the theme now follow from the page itself: putting the packs block
 * (productBundles) on the page IS the merchant's choice, so the product page asks LogiCommerce for its packs only then.
 *
 * The page's controller remembers it as soon as it knows the widgets ({@see MagicfrontTrait}); the batch reads it
 * without knowing the page. Null when nothing has been remembered (the docker renderer, a render without a page).
 */
final class PageWidgetFamilies {

    private static ?self $current = null;

    /** @param array<string, true> $families the families on the page */
    private function __construct(private readonly array $families) {
    }

    /** @param WidgetInstance[] $widgets flat list ({@see WidgetTypeCollector::flatten()}) */
    public static function of(array $widgets): self {
        $families = [];
        foreach ($widgets as $widget) {
            if (!$widget instanceof WidgetInstance || $widget->isChildStructurePseudo()) {
                continue;
            }
            $key = $widget->templateKey();
            if ($key === '') {
                continue;
            }
            $families[WidgetTypeCollector::familyOf($key)] = true;
        }
        return new self($families);
    }

    /** @param WidgetInstance[] $widgets flat list of the page this request paints */
    public static function remember(array $widgets): self {
        return self::$current = self::of($widgets);
    }

    public static function current(): ?self {
        return self::$current;
    }

    /** Tests only: a request starts with nothing remembered. */
    public static function forget(): void {
        self::$current = null;
    }

    /** Whether the page carries the family, in any version. */
    public function carries(string $family): bool {
        return isset($this->families[$family]);
    }
}
