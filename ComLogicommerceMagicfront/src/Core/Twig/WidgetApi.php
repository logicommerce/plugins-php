<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig;

use FWK\Core\Resources\RoutePaths;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\MagicfrontProductFunctions;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\MagicfrontTwigFunctions;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\WidgetSlotRenderer;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use SDK\Core\Dtos\ElementCollection;
use SDK\Enums\RouteType;
use Twig\Environment;
use Twig\Markup;

/**
 * What a widget template asks the plugin for when it is NEWER than the plugin in some store: `mff_api`, a variable of
 * every widget's context (#833). A template can ask `{% if mff_api is defined %}` and, when an older plugin does not
 * have it, paint what it painted before. A new Twig FUNCTION cannot be asked that way: an unknown function stops the
 * template from compiling and the widget paints nothing — which is why widgets already in stores never call one
 * (WidgetPluginFunctionsGuardTest).
 *
 * Accessors only (`get*`): the sandbox lets a template call them on the plugin's own objects (WidgetSecurityPolicy),
 * and Twig finds them from the short name — `mff_api.label('ORDER_BY', 'Ordenar por')` calls {@see getLabel}. Each one
 * is the same code as the function of the same job, so the two can never answer differently.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig
 */
final class WidgetApi {

    /** The context key the widget templates read. */
    public const VARIABLE = 'mff_api';

    private static ?self $instance = null;

    /** @var \WeakMap<Environment, self>|null one object per Twig environment that paints widgets */
    private static ?\WeakMap $byEnvironment = null;

    /** The environment painting the widget: a slot is rendered by the widgets macro of THAT environment. */
    private ?Environment $env = null;

    /** Without an environment: everything but {@see getWidgetSlotFor}, which then paints nothing. */
    public static function instance(): self {
        return self::$instance ??= new self();
    }

    /** The object for the widgets painted by `$env` — what every caller that has the environment hands out. */
    public static function forEnvironment(Environment $env): self {
        self::$byEnvironment ??= new \WeakMap();
        if (!isset(self::$byEnvironment[$env])) {
            $api = new self();
            $api->env = $env;
            self::$byEnvironment[$env] = $api;
        }
        return self::$byEnvironment[$env];
    }

    /** `mff_api.label(key, fallback)` = `mff_label(key, fallback)`: the storefront label in the shopper's language. */
    public function getLabel(string $key, string $fallback = ''): string {
        return MagicfrontTwigFunctions::label($key, $fallback);
    }

    /** `mff_api.productPrices(product)` = `mff_product_prices(product)`: the price the shop charges, or null. */
    public function getProductPrices(mixed $product): ?array {
        return MagicfrontProductFunctions::prices($product);
    }

    /**
     * `mff_api.bundlePrices(bundle)` = `mff_bundle_prices(bundle)`: what a pack charges, or null. Later than the first
     * API: a template asks `mff_api.bundlePrices is defined` too.
     */
    public function getBundlePrices(mixed $bundle): ?array {
        return MagicfrontProductFunctions::bundlePrices($bundle);
    }

    /** `mff_api.productStock(product)` = `mff_product_stock(product)`: the stock the shop shows, or null. */
    public function getProductStock(mixed $product): ?array {
        return MagicfrontProductFunctions::stock($product);
    }

    /** `mff_api.productCombinations(product)`: per combination id, the price it charges and whether it can be bought. */
    public function getProductCombinations(mixed $product): array {
        return MagicfrontProductFunctions::combinationRows($product);
    }

    /**
     * `mff_api.number(value)`: a NUMBER of the technical sheet with the store's decimal separator, never grouped nor
     * rounded (#2156). Later than the first API: a template asks `mff_api.number is defined` too.
     */
    public function getNumber(mixed $value): string {
        return MagicfrontProductFunctions::specNumber($value);
    }

    /**
     * `mff_api.date(value)`: a DATE of the technical sheet in the store's date format (#2156). Later than the first
     * API: a template asks `mff_api.date is defined` too.
     */
    public function getDate(mixed $value): string {
        return MagicfrontProductFunctions::specDate($value);
    }

    /**
     * `mff_api.searchUrl`: where a search form sends the shopper — LogiCommerce's search page in the language being
     * painted (`/es/es/search`), which reads the term from `q` like the store's own small search form
     * (FormFactory::getSearch). Before it, the forms of searchBox@1 and header@1 had `action="#"` and searching only
     * reloaded the same page (#1979). Empty where there is no storefront to route to (the preview renderer, which has
     * no FWK) or the route cannot be resolved: the template then keeps its `#`.
     */
    public function getSearchUrl(): string {
        if (!class_exists(RoutePaths::class)) {
            return '';
        }
        try {
            return RoutePaths::getPath(RouteType::SEARCH);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * `mff_api.newsletterAvailable`: true when the shop can take a newsletter sign-up, false when no mailing system is
     * connected and every address would be rejected (#2167), null when it cannot be known. Only the answer: the sign-up
     * widget says it with its own text, which the merchant edits per language (#6590). Later than the first API: a
     * template asks `mff_api.newsletterAvailable is defined` too, and treats null as «as before».
     */
    public function getNewsletterAvailable(): ?bool {
        return MagicfrontTwigFunctions::newsletterAvailable();
    }

    /** `mff_api.editorNote(key)` = `mff_editor_note(key)`: a notice for the merchant in the editor, never the shop. */
    public function getEditorNote(string $key): string {
        return MagicfrontTwigFunctions::editorNote($key);
    }

    /**
     * `mff_api.widgetSlotFor(_context, slotId, product, index)` = `mff_widget_slot_for(slotId, product, index)`: the LIST
     * slot `slotId` painted once (index 0 the editable one, the others marked copies). A function gets the template's
     * context from Twig; a method does not, so the template hands it over (`_context`).
     */
    public function getWidgetSlotFor(array $context, string $slotId, mixed $product = null, int $index = 0): Markup {
        if ($this->env === null) {
            return new Markup('', 'UTF-8');
        }
        return new Markup(WidgetSlotRenderer::renderRepeated($this->env, $context, $slotId, $product, $index), 'UTF-8');
    }

    /**
     * `mff_api.pluginTemplate(module, hook, variables)`: the twig the plugin `module` ships for the core hook `hook`
     * (`user/loginFormOauth`, `basket/paymentSystemsProperties`…), rendered with the variables the core macro passes.
     */
    public function getPluginTemplate(string $module, string $hook, array $variables = []): Markup {
        if ($this->env === null) {
            return new Markup('', 'UTF-8');
        }
        return new Markup(PluginTemplate::render($this->env, $module, $hook, $variables), 'UTF-8');
    }

    /**
     * `mff_api.postSlotFor(_context, slotId, post, index)`: {@see getWidgetSlotFor} for a blog post (E31, #5937) — the
     * LIST slot `slotId` painted once with `page.post` = `post` on its pieces, so the post's pieces are the card of
     * «Artículos» as they are the post page. Later than the first API: a template asks `mff_api.postSlotFor is
     * defined` too.
     */
    public function getPostSlotFor(array $context, string $slotId, mixed $post = null, int $index = 0): Markup {
        if ($this->env === null) {
            return new Markup('', 'UTF-8');
        }
        return new Markup(
            WidgetSlotRenderer::renderRepeated($this->env, $context, $slotId, $post, $index, WidgetSlotRenderer::REPEAT_POST),
            'UTF-8'
        );
    }

    /**
     * `mff_api.checkoutSteps(_context)`: the steps of the multi-step checkout of the widget's own document, in order,
     * so the progress bar paints the checkout's steps and titles. Empty when the document has no multi-step checkout.
     *
     * @return PluginPage[]
     */
    public function getCheckoutSteps(array $context): array {
        $page = $context['page'] ?? null;
        if (!$page instanceof PluginPage) {
            return [];
        }
        foreach (WidgetLocator::all(new ElementCollection(['items' => $page->getDocumentPages()])) as $widget) {
            if ($widget->getCustomType() === WidgetFamily::ONE_PAGE_CHECKOUT && ($widget->getModuleSettings()['checkoutMode'] ?? '') === 'multiStep') {
                return array_values(array_filter($widget->getSubpages() ?? [], static fn(PluginPage $step): bool => ($step->getSlotId() ?? '') === ''));
            }
        }
        return [];
    }

    /**
     * `mff_api.recordSlotFor(_context, slotId, record, index)`: {@see getPostSlotFor} for a record of the customer's
     * account (11-11-2026) — the slot `slotId` painted with `page.record` = `record` on its pieces, so an order's number,
     * date, status and actions are pieces of the order card, of the last-order card and of the order detail alike.
     * Later than the first API: a template asks `mff_api.recordSlotFor is defined` and keeps its fixed card otherwise.
     */
    public function getRecordSlotFor(array $context, string $slotId, mixed $record = null, int $index = 0): Markup {
        if ($this->env === null) {
            return new Markup('', 'UTF-8');
        }
        return new Markup(
            WidgetSlotRenderer::renderRepeated($this->env, $context, $slotId, $record, $index, WidgetSlotRenderer::REPEAT_RECORD),
            'UTF-8'
        );
    }
}
