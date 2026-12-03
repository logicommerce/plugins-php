<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Utils;
use FWK\Core\Theme\Theme;
use FWK\Enums\TwigContentTypes;
use FWK\Twig\TwigLoader;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetTypeCollector;
use Plugins\ComLogicommerceMagicfront\Core\Twig\ContextBuilder;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\MagicfrontTwigFunctions;
use Plugins\ComLogicommerceMagicfront\Core\Twig\PluginTwigBootstrap;
use Plugins\ComLogicommerceMagicfront\Core\Twig\WidgetTemplateRenderer;
use Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetTemplate;
use Plugins\ComLogicommerceMagicfront\Enums\MagicfrontControllerData;

/**
 * Shared widget → HTML rendering for plugin-route handlers: builds the widget Twig environment
 * (plugin globals + template list) and renders a widget template. Storefront-safe — no dcsapi,
 * no auth — so both the editor GetWidget path and storefront content handlers reuse it.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits
 */
trait WidgetTwigRenderingTrait {

    /**
     * Extract templateHtml from already-fetched templates, filtered to the given types.
     *
     * @param  string[]                    $types
     * @param  array $allTemplates
     * @return array       HTML indexed by type
     */
    protected function buildWidgetTemplateList(array $types, array $allTemplates): array {
        $list = [];
        foreach ($types as $type) {
            $template = WidgetTypeCollector::resolveByKey($allTemplates, $type);
            if ($template === null) {
                continue;
            }
            $html = $template->getTemplateHtml();
            if ($html !== '') {
                $list[$type] = $html;
            }
        }
        return $list;
    }

    /**
     * Whether this render serves the editor CANVAS (widgets show their `mff_isCanvasMode()` mock) or the
     * storefront (widgets show real data). It cannot be sniffed: {@see \Plugins\ComLogicommerceMagicfront\Core\Resources\RenderMode::isCanvasMode()}
     * needs `Sec-Fetch-Dest: iframe`, which an XHR never sends, so each handler declares itself.
     * Default true for the editor's `getWidget` refresh; {@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\WidgetContentHandler}
     * overrides it to false — it is the STOREFRONT reload, and a mock there would replace the visitor's
     * real content with placeholder rows.
     */
    protected function rendersCanvas(): bool {
        return true;
    }

    /**
     * @param array $widgetTemplateList
     */
    protected function buildTwigEnvironment(
        ComLogicommerceMagicfrontController $controller,
        array $widgetTemplateList
    ): \Twig\Environment {
        $twig = new TwigLoader(Theme::getInstance());
        $twig->load([], 0, true);

        $controller->addWidgetTwigBaseFunctions($twig);
        $controller->addWidgetTwigBaseExtensions($twig);

        $twigEnv  = $twig->getTwigEnvironment();
        // The page's own Twig set: a widget refreshed on its own paints with what the page paints it with. The plugin
        // route is a JSON controller, so its base set is JSON's, without the store's HTML functions and filters — among
        // them FWK's `date` (TwigFunctionsHtml::localizedDateFilter, the store's time zone), which replaces Twig's. Both
        // environments share the compiled-template cache: postMeta compiled by the page and run here called `date`
        // with the other filter's signature, a TypeError, and the piece came out as «not shown» (03-11-2026).
        Loader::twigFunctions(TwigContentTypes::HTML)->addFunctions($twigEnv);
        Loader::twigExtensions(TwigContentTypes::HTML)->addExtensions($twigEnv);
        $pluginDir = Utils::getCamelFromSnake(ComLogicommerceMagicfrontController::PLUGIN_MODULE, '.');
        $pharPath = \Phar::running();
        if (strlen($pharPath) === 0) {
            $pharPath = PLUGINS_LOAD_PATH . '/' . $pluginDir;
        }
        $twigCoreTemplatesPath = $pharPath . '/twigCoreTemplates';

        if (is_dir($twigCoreTemplatesPath)) {
            $twigEnv->getLoader()->addPath($twigCoreTemplatesPath);
        }

        /* The store's categories cost a call (the sample store's in the editor, the AREA tree in the shop), so a widget
           painted alone gets them only when one of its templates paints them. Without them the header's category menu,
           repainted alone after each change in the header editor, came back with no category: blank (19-11-2026). */
        $withNav = MagicfrontTwigFunctions::readsCategories($widgetTemplateList);
        PluginTwigBootstrap::apply($twigEnv, ContextBuilder::fromSession(withNav: $withNav, canvasMode: $this->rendersCanvas()));

        $defaultData = $controller->getDefaultDataForWidgetRender();
        foreach ($defaultData as $key => $value) {
            $twigEnv->addGlobal($key, $value);
        }

        $twigEnv->addGlobal(MagicfrontControllerData::WIDGET_TEMPLATE_LIST, $widgetTemplateList);

        return $twigEnv;
    }

    /**
     * @param array $widgetTemplateList
     * @param array  $twigData
     */
    protected function renderWidgetHtml(
        \Twig\Environment $twigEnv,
        string $widgetType,
        array $widgetTemplateList,
        array $twigData
    ): string {
        if (empty($widgetTemplateList[$widgetType])) {
            throw new \Exception("Template not found in API response for widget type: {$widgetType}");
        }
        // The same sandboxed render as the widgets macro (WidgetTemplateRenderer): a refused or broken template
        // paints its empty marker and logs one line instead of failing the whole refresh.
        return WidgetTemplateRenderer::render(
            $twigEnv,
            $widgetTemplateList[$widgetType],
            $twigData,
            $widgetType,
            (string) ($twigData['widgetId'] ?? '')
        );
    }
}
