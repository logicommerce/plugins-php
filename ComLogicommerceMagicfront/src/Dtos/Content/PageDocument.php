<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Dtos\Content;

use Plugins\ComLogicommerceMagicfront\Core\Services\WidgetToPageTransformer;
use Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetInstanceCollection;
use Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetTemplate;
use Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetTemplateCollection;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetTypeCollector;
use SDK\Core\Dtos\Element;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Dtos\Traits\ElementTrait;

/**
 * A published MagicFront PAGE blob (a page's own content), hydrated straight from its pageContent
 * JSON the way the SDK hydrates API responses — the content counterpart of {@see ChromeDocument}.
 * Replaces the manual PublishedPageContent decode/toWidgetInstances/toPages/toTemplates helpers.
 *
 * The storefront render path is reused verbatim; only WHERE the data comes from changes. The editor
 * fetches widgets/templates from dcsapi; production reads them from the blob inside the already
 * loaded page, so it makes ZERO requests to dcsapi (customers are unauthenticated for that API).
 *
 * Blob shape: { "content": { "languages": [...], "widgets": [ &lt;tree&gt; ] }, "schema": [ ... ] }.
 * Runtime-only (SDK DTOs); never referenced by the docker PHAR renderer.
 *
 * @package Plugins\ComLogicommerceMagicfront\Dtos\Content
 */
class PageDocument extends Element {
    use ElementTrait;

    protected ?PageContent $content = null;

    protected ?WidgetTemplateCollection $schema = null;

    protected function setContent(array $content): void {
        $this->content = new PageContent($content);
    }

    protected function setSchema(array $schema): void {
        $this->schema = new WidgetTemplateCollection(['items' => $schema]);
    }

    /**
     * Hydrate from a page's pageContent, plain or compressed ({@see PublishedBlob}). Returns null when absent or not a MagicFront page
     * (no content.widgets), so a normal LogiCommerce page renders untouched.
     */
    public static function fromJson(?string $blob): ?self {
        $blob = PublishedBlob::json($blob);
        if ($blob === null || $blob === '') {
            return null;
        }
        try {
            $data = json_decode($blob, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($data) || !isset($data['content']['widgets']) || !is_array($data['content']['widgets'])) {
            return null;
        }
        return new self($data);
    }

    /** The family's page type from the blob, '' when the blob predates it. */
    public function pageType(): string {
        return $this->content?->getPageType() ?? '';
    }

    /** @return string[]|null the published account page's sections ({@see PageContent::getAccountSections()}). */
    public function accountSections(): ?array {
        return $this->content?->getAccountSections();
    }

    /** Whether the published account page has nothing to show a signed-in shopper ({@see PageContent::isAccountSignedInEmpty()}). */
    public function signedInEmpty(): bool {
        return $this->content?->isAccountSignedInEmpty() ?? false;
    }

    public function widgets(): ?WidgetInstanceCollection {
        return $this->content?->getWidgets();
    }

    /** The widget tree transformed to Page DTOs for PageRelationResolver. */
    public function toPages(): ?ElementCollection {
        return WidgetToPageTransformer::transform($this->widgets());
    }

    /** @return array the full schema keyed by template id (== widget type), unfiltered. */
    public function templatesById(): array {
        return $this->schema?->byId() ?? [];
    }

    /**
     * The widget families the page paints, nested ones too (`heading@2` → `heading`): the account page asks whether it
     * has a form to sign in or to create an account (#9892).
     *
     * @return string[]
     */
    public function widgetFamilies(): array {
        $families = [];
        foreach (WidgetTypeCollector::flatten($this->widgets()?->getItems() ?? []) as $widget) {
            $families[] = WidgetTypeCollector::familyOf($widget->templateKey());
        }
        return array_values(array_unique($families));
    }
}
