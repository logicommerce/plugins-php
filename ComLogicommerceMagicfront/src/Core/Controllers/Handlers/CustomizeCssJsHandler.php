<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers;

use FWK\Core\Resources\Language;
use FWK\Core\Resources\Response;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\CssGeneratorTrait;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\JsGeneratorTrait;
use Plugins\ComLogicommerceMagicfront\Core\Resources\MagicfrontUtils;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetTypeCollector;
use Plugins\ComLogicommerceMagicfront\Enums\FunctionType;
use Plugins\ComLogicommerceMagicfront\Enums\PreviewPageParam;
use Plugins\ComLogicommerceMagicfront\Services\WidgetsService;

/**
 * Builds the per-page widget CSS+JS for the editor canvas hot-reload — type
 * `customizeCssJs` returns `{css, js}` as JSON for the canvas runtime to swap
 * in without a full page reload.
 *
 * Storefront does NOT use this endpoint: MagicfrontTrait inlines `<style>` /
 * `<script>` straight into the page via WidgetAssetsBuilder, with no extra
 * HTTP round-trip.
 *
 * No server-side caching: every request runs the full pipeline (dcsapi
 * fetch + generators). Emits `Cache-Control: no-store` so the canvas always
 * sees the just-edited state.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers
 */
class CustomizeCssJsHandler extends AbstractCustomizeHandler {

    use CssGeneratorTrait;
    use JsGeneratorTrait;

    public function supports(string $type): bool {
        return $type === FunctionType::CUSTOMIZE_CSS_JS;
    }

    public function isRawResponse(): bool {
        return true;
    }

    public function getRawResponseContentType(): ?string {
        return 'application/json; charset=' . \CHARSET;
    }

    public function getRawResponseContent(ComLogicommerceMagicfrontController $controller): ?string {
        // Canvas hot-reload needs fresh data on every request, not the cached
        // last-published state.
        WidgetsService::getInstance()->disableCache();
        Response::addHeader('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        // #4353: `mfPage` first, the old `page` while editors still send it — the same page the canvas painted.
        $pageId   = PreviewPageParam::fromRequest($controller);
        // The language the canvas paints (`mff_lang`), as the page itself: the store's default one may be another, and one
        // the editor's session does not know gets a 400 and leaves the canvas without styles.
        $language = MagicfrontUtils::contentLanguage(Language::getInstance()->getLanguage());

        if (empty($pageId) || !$this->isValidPageId($pageId)) {
            return json_encode($this->emptyData());
        }
        return json_encode($this->buildOutput($pageId, $language));
    }

    /**
     * @return array
     */
    private function buildOutput(string $pageId, string $language): array {
        $widgets     = $this->getPageWidgets($pageId, $language);
        // Version-anchored keys (`button@1`), never bare families: the family id resolves to the LATEST
        // version of the catalog, so a page mixing `button@1` instances with a `button@2` piece received
        // only the v2 stylesheet and every v1 button lost its own rules (filled/outline variants, borders).
        // Each anchored key fetches its own template, and the CSS generator emits one block per version.
        $widgetTypes = WidgetTypeCollector::templateKeysFromWidgets($widgets);
        if (empty($widgetTypes)) {
            return $this->emptyData();
        }
        $templates = WidgetsService::getInstance()->getWidgetTemplatesForTypes($widgetTypes);
        return [
            'css' => $this->generateCss($widgets, $templates),
            'js'  => $this->generateJs($templates),
        ];
    }

    /**
     * @return array
     */
    private function emptyData(): array {
        return [
            'css' => "/* Magic front Custom CSS: No widgets */\n",
            'js'  => "// Magic front Custom JavaScript: No widgets\n",
        ];
    }
}
