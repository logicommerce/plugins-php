<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Services\WidgetsService;

/**
 * The header's category bar as the EDITOR paints it, in its canvas and in its preview tab (05-11-2026): the sample
 * store's catalogue, as the pages paint the sample product, category and blog there, instead of whatever the store has
 * loaded — a test store showed a menu of QA leftovers. The bar is
 * the dropdown's full branch (`GET /samples/category-dropdown`, «Salón y comedor») FIRST, then the sample top categories
 * (`GET /samples/categories`), each with the shape of an entry of mff_getCategories(). Asked once per request.
 *
 * Empty when the backend does not answer or answers something else: the caller then paints the store's own categories,
 * so the menu is never left empty. In the store nobody calls it.
 */
final class SampleCategories {

    /** @var array<string, array> */
    private static array $byLanguage = [];

    private function __construct() {
    }

    /** @return array the bar's entries, or [] when the samples cannot be read */
    public static function forEditor(?string $routeLanguage): array {
        $language = MagicfrontUtils::contentLanguage($routeLanguage);
        if (array_key_exists($language, self::$byLanguage)) {
            return self::$byLanguage[$language];
        }
        return self::$byLanguage[$language] = self::read($language);
    }

    private static function read(string $language): array {
        try {
            $branch = WidgetsService::getInstance()->getSample('category-dropdown', $language);
            $rest = WidgetsService::getInstance()->getSample('categories', $language);
        } catch (\Throwable) {
            return [];
        }
        if (!self::isEntry($branch) || !is_array($rest['categories'] ?? null)) {
            return [];
        }
        unset($branch['$comment']);
        $bar = [$branch];
        foreach ($rest['categories'] as $entry) {
            if (self::isEntry($entry)) {
                $bar[] = $entry;
            }
        }
        return $bar;
    }

    private static function isEntry(mixed $entry): bool {
        return is_array($entry) && isset($entry['id'], $entry['name']) && is_array($entry['subcategories'] ?? null);
    }
}
