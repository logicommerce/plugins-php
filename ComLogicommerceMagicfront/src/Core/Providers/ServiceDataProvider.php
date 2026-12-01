<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Providers;

use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;

/**
 * Attaches `page.service.*` ({@see ServiceDataRegistry}) on the full page and on a single widget's render. In the editor
 * canvas only the store's configuration ({@see ServiceDataRegistry::inCanvas()}): a shopper's data comes from the samples.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Providers
 */
class ServiceDataProvider implements WidgetDataProvider {

    private const READ = 'page.service';

    /**
     * No fixed widget-type list: the provider serves whatever templates read its keys.
     *
     * @return string[]
     */
    public function handledTypes(): array {
        return [];
    }

    /** Whether a template of the render reads `page.service`. */
    public function appliesTo(ProviderContext $ctx): bool {
        return $ctx->templatesReference(self::READ);
    }

    /** Nothing to batch: each source is fetched by its own service. */
    public function addBatch(BatchRequests $requests, ProviderContext $ctx): void {
    }

    /** Reads the templates of the widgets the render paints; a single widget's render has no session to gate on. */
    public function attach(?ElementCollection $pages, ProviderContext $ctx): void {
        if ($pages === null) {
            return;
        }
        $readers = [];
        foreach (WidgetLocator::all($pages) as $widget) {
            if ($ctx->isPainted((string) $widget->getCustomType())) {
                $readers[] = [$widget, $ctx->templateOf((string) $widget->getTemplateKey())];
            }
        }
        $session = $ctx->session();
        $logged = $session === null ? null : !empty($session->getBasket()?->getAccount()?->getId());
        ServiceDataRegistry::attachRead($pages, $readers, $logged, $ctx->fullRender(), $ctx->canvasMode());
    }

    /**
     * @return array
     */
    public function sharedData(ProviderContext $ctx): array {
        return [];
    }
}
