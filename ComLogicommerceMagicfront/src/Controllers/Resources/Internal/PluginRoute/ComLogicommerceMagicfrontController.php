<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute;

use FWK\Core\Controllers\BaseJsonController;
use FWK\Core\FilterInput\FilterInput;
use FWK\Core\FilterInput\FilterInputHandler;
use FWK\Core\Resources\Response;
use FWK\Core\Resources\Session;
use FWK\Enums\Parameters;
use Plugins\ComLogicommerceMagicfront\Enums\FunctionType;
use Plugins\ComLogicommerceMagicfront\Enums\PreviewPageParam;
use Plugins\ComLogicommerceMagicfront\Enums\SampleSituationParam;
use FWK\Twig\TwigLoader;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\CustomizeCssJsHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\CustomizeDesignStyleHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\CustomizeDesignScriptHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\BlogActionHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\BlogCommentsHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\BlogPickHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\GetWidgetHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\WidgetStreamHandler;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers\WidgetContentHandler;
use Plugins\ComLogicommerceMagicfront\Core\Interfaces\PluginRouteHandlerInterface;
use SDK\Core\Dtos\Element;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Common\Route;

/**
 * Plugin-route dispatcher for Magicfront editor AJAX calls. Routes each
 * incoming request to a handler that matches the `type` parameter:
 *  - `customizeCssJs` → CSS + JS bundle for the current page's widgets.
 *  - `getWidget`      → HTML/CSS/JS of a single widget (live preview).
 *
 * Handlers implement PluginRouteHandlerInterface. The controller picks the
 * first handler whose `supports()` returns true. If the handler declares a
 * raw response, its content-type and body are streamed directly; otherwise
 * the controller falls back to BaseJsonController's DTO flow.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute
 */
class ComLogicommerceMagicfrontController extends BaseJsonController {

    public const PLUGIN_MODULE = 'com.logicommerce.magicfront';

    /** @var PluginRouteHandlerInterface[] */
    private array $handlers = [];

    private ?PluginRouteHandlerInterface $handler = null;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->handlers = [
            new CustomizeDesignStyleHandler(),
            new CustomizeDesignScriptHandler(),
            new CustomizeCssJsHandler(),
            new WidgetContentHandler(),
            new WidgetStreamHandler(),
            new GetWidgetHandler(),
            // The blog (E31, #5937): more comments, the post's actions and the editor's list to pick a real one.
            new BlogCommentsHandler(),
            new BlogActionHandler(),
            new BlogPickHandler(),
        ];
    }

    /**
     * Read request params from the GET query string.
     *
     * @see FilterInputHandler
     */
    protected function getOriginParams(): int {
        return FilterInputHandler::PARAMS_FROM_GET;
    }

    /**
     * Defines expected input parameters.
     */
    protected function getFilterParams(): array {
        $noMod = [FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false];
        return [
            Parameters::WIDGET_ID => new FilterInput($noMod),
            // pId: the blob the widget lives in, sent by widgetContent AJAX so the endpoint works even
            // when the request Referer is missing/stripped and on any page (not just the account area).
            Parameters::P_ID      => new FilterInput($noMod),
            Parameters::PAGE      => new FilterInput($noMod),
            PreviewPageParam::NAME => new FilterInput($noMod),
            Parameters::TYPE      => new FilterInput($noMod),
            Parameters::LANGUAGE  => new FilterInput($noMod),
            // id: the selected shopping list (or other row-list) the live-reload AJAX operates on.
            Parameters::ID        => new FilterInput($noMod),
            // Design routes: PAGE carries the page type, TEMPLATE the design key.
            // Both are declared in Parameters.php so Varnish forwards them
            // (custom query params would be stripped by the cache layer).
            Parameters::TEMPLATE  => new FilterInput($noMod),
            // The editor's product simulator, forwarded by the per-widget refresh like the canvas URL does.
            SampleSituationParam::STOCK   => new FilterInput($noMod),
            SampleSituationParam::OFFER   => new FilterInput($noMod),
            SampleSituationParam::REVIEWS => new FilterInput($noMod),
            SampleSituationParam::LISTING => new FilterInput($noMod),
            SampleSituationParam::WISHLIST => new FilterInput($noMod),
            // The account page's «Who is looking?» (#4502).
            SampleSituationParam::VIEWER  => new FilterInput($noMod),
            SampleSituationParam::ACCOUNT => new FilterInput($noMod),
            SampleSituationParam::LINK    => new FilterInput($noMod),
            SampleSituationParam::LICENSES => new FilterInput($noMod),
            SampleSituationParam::ORDER   => new FilterInput($noMod),
            SampleSituationParam::AUTH    => new FilterInput($noMod),
            SampleSituationParam::BASKET  => new FilterInput($noMod),
            // The blog's simulator (E31, #5937).
            SampleSituationParam::BLOG_IMAGES        => new FilterInput($noMod),
            SampleSituationParam::BLOG_POSTS         => new FilterInput($noMod),
            SampleSituationParam::BLOG_COMMENTS      => new FilterInput($noMod),
            SampleSituationParam::BLOG_SEARCH        => new FilterInput($noMod),
            SampleSituationParam::BLOG_COMMENTS_MODE => new FilterInput($noMod),
            // The editor's list to pick a real post, category, tag or author: its search and page size.
            Parameters::Q         => new FilterInput($noMod),
            Parameters::PER_PAGE  => new FilterInput($noMod),
            // `getWidgets`: the comma-separated ids of the widgets to render in one request.
            FunctionType::WIDGET_IDS_PARAM => new FilterInput($noMod),
            // `widgetContent`: the chrome kind whose published document holds the widget (the basket panel's pieces).
            FunctionType::CHROME_PARAM => new FilterInput($noMod),
        ];
    }

    protected function initializeAppliedParameters(): void {
        parent::initializeAppliedParameters();
        $type          = (string) ($this->getRequestParam(Parameters::TYPE, false) ?? '');
        $this->handler = $this->resolveHandler($type);
    }

    public function run(array $additionalData = [], ?string $header = null): void {
        // The parent flow does not guarantee initializeAppliedParameters() has
        // been called before run(), so make sure the handler is resolved first.
        if ($this->handler === null) {
            $this->initializeAppliedParameters();
        }

        try {
            if ($this->handler !== null && $this->handler->isRawResponse()) {
                $this->streamRawResponse($this->handler);
                return;
            }
            parent::run($additionalData, $header);
        } catch (\Throwable $e) {
            $this->streamErrorResponse($e);
        }
    }

    protected function getResponseData(): ?Element {
        return $this->handler?->handle($this);
    }

    public function getRequestParamValue(string $parameter, bool $required = true, mixed $default = null): mixed {
        return $this->getRequestParam($parameter, $required, $default);
    }

    public function getControllerRoute(): Route {
        return $this->getRoute();
    }

    /** The visitor's session, for the handlers that check who may act (the blog's comments). */
    public function getControllerSession(): ?Session {
        return $this->getSession();
    }

    public function addWidgetTwigBaseFunctions(TwigLoader $twig): void {
        $this->addTwigBaseFunctions($twig);
    }

    public function addWidgetTwigBaseExtensions(TwigLoader $twig): void {
        $this->addTwigBaseExtensions($twig);
    }

    public function getDefaultDataForWidgetRender(): array {
        return $this->getDefaultData();
    }

    private function resolveHandler(string $type): ?PluginRouteHandlerInterface {
        foreach ($this->handlers as $handler) {
            if ($handler->supports($type)) {
                return $handler;
            }
        }
        return null;
    }

    private function streamRawResponse(PluginRouteHandlerInterface $handler): void {
        $contentType = $handler->getRawResponseContentType();
        $isJs        = $contentType !== null && str_contains($contentType, 'javascript');

        Response::setType($isJs ? Response::TYPE_JS : Response::TYPE_CSS);

        if ($contentType !== null) {
            Response::addHeader('Content-Type: ' . $contentType);
        }

        Response::output($handler->getRawResponseContent($this) ?? '');
    }

    private function streamErrorResponse(\Throwable $e): void {
        $contentType = $this->handler?->getRawResponseContentType() ?? 'text/plain';
        Response::addHeader('Content-Type: ' . $contentType);

        if (str_contains($contentType, 'javascript')) {
            Response::output('// ERROR: ' . str_replace(['//', '/*', '*/'], '', $e->getMessage()));
        } else {
            Response::output('/* ERROR: ' . str_replace(['*/', '/*'], '', $e->getMessage()) . ' */');
        }
    }

    /**
     * @see BaseJsonController::setBatchData()
     */
    protected function setBatchData(BatchRequests $request): void {
    }

    /**
     * @see BaseJsonController::setControllerBaseBatchData()
     */
    final protected function setControllerBaseBatchData(BatchRequests $requests): void {
    }
}
