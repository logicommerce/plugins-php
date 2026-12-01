<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers;

use FWK\Core\Resources\Response;
use FWK\Enums\Parameters;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\MagicfrontLogger;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Core\Services\RouteResolver;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\FunctionType;

/**
 * `widgetStream`: the widgets in `widgetId`, one JSON line `{id, html}` each, sent the moment it is painted.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers
 */
class WidgetStreamHandler extends WidgetContentHandler {

    private const STREAM_HEADER = 'X-Mff-Stream';

    public function supports(string $type): bool {
        return $type === FunctionType::WIDGET_STREAM;
    }

    public function getRawResponseContentType(): ?string {
        return 'application/x-ndjson; charset=' . \CHARSET;
    }

    public function getRawResponseContent(ComLogicommerceMagicfrontController $controller): ?string {
        Response::setType(Response::TYPE_JSONL);
        Response::output('');
        header(self::STREAM_HEADER . ': 1');
        header('X-Accel-Buffering: no');
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        foreach ($this->widgets($controller) as $id => $html) {
            echo json_encode(['id' => $id, 'html' => $html], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), "\n";
            flush();
        }
        return '';
    }

    /** Each requested widget painted from the current session; the stream just ends when the page cannot be read. */
    private function widgets(ComLogicommerceMagicfrontController $controller): \Generator {
        $pId = (string) ($controller->getRequestParamValue(Parameters::P_ID, false) ?? '');
        if ($pId === '') {
            $pId = RouteResolver::refererPagePId();
        }
        $ids = array_values(array_filter(array_map('trim', explode(',', (string) ($controller->getRequestParamValue(Parameters::WIDGET_ID, false) ?? '')))));
        if ($pId === '' || $ids === []) {
            return;
        }
        try {
            $document = PluginProperties::loadPageDocument($pId);
            if ($document === null) {
                return;
            }
            $pages = $document->toPages();
            $widgets = [];
            foreach ($ids as $id) {
                $widget = WidgetLocator::findById($pages, $id);
                if ($widget !== null) {
                    $widgets[$id] = $widget;
                }
            }
            yield from $this->renderEach($controller, $document->templatesById(), $widgets);
        } catch (\Throwable $e) {
            MagicfrontLogger::record('warning', MagicfrontLogger::WIDGET_STREAM_FAILED, 'Widget stream failed', ['errorClass' => $e::class, 'errorMessage' => $e->getMessage()]);
        }
    }
}
