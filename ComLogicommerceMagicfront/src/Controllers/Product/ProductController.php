<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Product;

use FWK\Controllers\Product\ProductController as FWKProductController;
use FWK\Core\Controllers\Controller;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\RoutePaths;
use FWK\Core\Resources\Session;
use FWK\Core\Resources\Utils;
use FWK\Enums\RouteTypes\InternalProduct;
use FWK\Enums\Services;
use FWK\Services\Dtos\BundleDefinitionsWithGroupings;
use FWK\ViewHelpers\Product\ProductJsonData;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\MagicfrontTrait;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BundleOptionsResolver;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WeekStart;
use Plugins\ComLogicommerceMagicfront\Core\Resources\ProductCustomTagNames;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Enums\CustomTagType;
use SDK\Services\Parameters\Groups\CustomTagsParametersGroup;
use SDK\Dtos\Catalog\Product\Product;
use SDK\Dtos\Common\Route;

/**
 * Plugin override for the storefront product route (RouteType::PRODUCT).
 *
 * MagicFront flow (Motor A): the product detail page is a SINGLETON MagicFront page
 * (pId 'mff_PRODUCT') whose widget blob is the template painted for EVERY product.
 * FWK's base ProductController keeps the real Product in `controllerItem` (so its SEO,
 * ViewHelper and product macros stay intact); the 'mff_PRODUCT' template page whose blob is
 * rendered is resolved generically by {@see MagicfrontTrait::magicfrontPage()}. The route Product
 * is exposed via {@see routeProduct()} so MagicfrontTrait attaches it to every widget page
 * (PageRelationResolver::attachProduct) as `page.product`.
 *
 * When no 'mff_PRODUCT' page exists magicfrontPage() is null and the trait renders nothing
 * (the plugin only owns this route when PRODUCT is in `availablepages`, or in preview via mfToken).
 *
 * @see FWKProductController
 * @see \Plugins\ComLogicommerceMagicfront\Controllers\HomeController
 * @see \Plugins\ComLogicommerceMagicfront\Core\Resources\PageRelationResolver::attachProduct()
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Product
 */
class ProductController extends FWKProductController {
    use MagicfrontTrait;

    private const BUNDLE_DEFINITIONS_KEY = 'mffProductBundleDefinitions';

    private const COMMENTS_KEY = 'mffProductComments';

    private const CUSTOM_TAGS_KEY = 'mffProductCustomTags';

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->magicfrontInit($route);
    }

    protected function setBatchData(BatchRequests $requests): void {
        parent::setBatchData($requests);
        // First: in the editor it reads the page's widgets, and the packs ask what the page carries (#4347).
        $this->setMagicfrontBatchData($requests);
        $this->addBundleDefinitions($requests);
        $this->addComments($requests);
        $this->addProductCustomTags($requests);
    }

    /** The commerce's PRODUCT custom-tag definitions — the only source of a tag's localized NAME
     *  (the product itself carries `customTagValues` keyed by pId, no names). */
    private function addProductCustomTags(BatchRequests $requests): void {
        Loader::service(Services::BASKET)->addGetCustomTags($requests, self::CUSTOM_TAGS_KEY, self::productCustomTagsPage(1));
    }

    /** One page of the PRODUCT custom tag catalogue, at the largest page size the API accepts (#2519). */
    private static function productCustomTagsPage(int $page): CustomTagsParametersGroup {
        $params = new CustomTagsParametersGroup();
        $params->setType(CustomTagType::PRODUCT);
        $params->setPerPage(ProductCustomTagNames::PER_PAGE);
        $params->setPage($page);
        return $params;
    }

    /**
     * The pages given of the PRODUCT custom tag catalogue, in ONE batch call (FWK's getAllElementCollectionItems does
     * the same): they went one by one, a call per page (#4360). Keyed by page number; a page the API did not answer is
     * missing or not an ElementCollection.
     *
     * @param list<int> $pages
     *
     * @return array<int, mixed>
     */
    private static function productCustomTagsPages(array $pages): array {
        $requests = new BatchRequests();
        foreach ($pages as $page) {
            Loader::service(Services::BASKET)->addGetCustomTags($requests, self::CUSTOM_TAGS_KEY . $page, self::productCustomTagsPage($page));
        }
        $answers = BatchService::getInstance()->send($requests);
        $byPage = [];
        foreach ($pages as $page) {
            $byPage[$page] = $answers[self::CUSTOM_TAGS_KEY . $page] ?? null;
        }
        return $byPage;
    }

    private function addBundleDefinitions(BatchRequests $requests): void {
        if (!$this->showsBundles()) {
            return;
        }
        Loader::service(Services::PRODUCT)->addGetBundleDefinitions($requests, self::BUNDLE_DEFINITIONS_KEY, $this->getRoute()->getId());
    }

    /**
     * Whether this product page asks for its packs: when the page carries the packs block (productBundles, any version),
     * the merchant's choice. A page without it does not ask (nothing would paint them). When the page is not known the
     * packs are asked for. The store theme's `showBundles` no longer counts (the user's decision of 15-10, #6972: nothing
     * in MagicFront depends on the theme configuration).
     */
    private function showsBundles(): bool {
        $families = $this->pageWidgetFamilies();
        return $families === null || $families->carries('productBundles');
    }

    private function addComments(BatchRequests $requests): void {
        Loader::service(Services::PRODUCT)->addGetComments($requests, self::COMMENTS_KEY, $this->getRoute()->getId());
    }

    protected function setData(array $additionalData = []): void {
        parent::setData($additionalData);
        $this->setMagicfrontData();
    }

    protected function routeProduct(): ?Product {
        $product = $this->getControllerData(Controller::CONTROLLER_ITEM);
        return $product instanceof Product ? $product : null;
    }

    /** pId → `{name, controlType}` of every PRODUCT custom tag, for `page.productCustomTags` (`mff_product_specs`). */
    protected function routeProductCustomTags(): array {
        $tags = $this->getControllerData(self::CUSTOM_TAGS_KEY);
        return ProductCustomTagNames::fromPages($tags instanceof ElementCollection ? $tags : null,
            static fn(array $pages): array => self::productCustomTagsPages($pages));
    }

    protected function routeProductBundles(): ?BundleDefinitionsWithGroupings {
        $definitions = $this->getControllerData(self::BUNDLE_DEFINITIONS_KEY);
        if (!$definitions instanceof ElementCollection) {
            return null;
        }
        return new BundleDefinitionsWithGroupings($this->getRoute()->getId(), $definitions->getItems());
    }

    /** The route product's related PRODUCTS as a flat list → `page.productRelated`, read by the
     *  productRelated widget. Delegates to {@see MagicfrontTrait::buildProductRelated()} with the
     *  Product service (pId-based block filtering temporarily disabled). */
    protected function routeProductRelated(): array {
        return $this->buildProductRelated($this->getRoute()->getId(), Loader::service(Services::PRODUCT));
    }

    /** The route product's related-items GROUPS → `page.productRelatedGroups`, read by the productSiblings widget. */
    protected function routeProductRelatedGroups(): array {
        return $this->buildProductRelatedGroups($this->getRoute()->getId(), Loader::service(Services::PRODUCT));
    }

    /** The route product's comments, attached to every widget page as `page.comments`. */
    protected function routeComments(): array {
        $comments = $this->getControllerData(self::COMMENTS_KEY);
        return $comments instanceof ElementCollection ? $comments->getItems() : [];
    }

    protected function routeBundleLabels(): array {
        if (!$this->routeProduct() instanceof Product) {
            return [];
        }
        $weekStart = WeekStart::fromCalendar($this->commerceCalendar) ?? 0;
        return BundleOptionsResolver::build($this->getLanguageSheet(), $this->getRoute(), $weekStart);
    }

    protected function routeProductJson(): array {
        $product = $this->routeProduct();
        if (!$product instanceof Product) {
            return [];
        }
        return (new ProductJsonData($product))->output();
    }

    protected function routeWishlist(): array {
        $product = $this->routeProduct();
        if (!$product instanceof Product) {
            return [];
        }
        $wishlist = Session::getInstance()->getAggregateData()->getWishlist();
        return [
            'isLogged'    => Utils::isSessionLoggedIn(),
            'ids'         => $wishlist ? $wishlist->getItemIdList() : [],
        ];
    }

    protected function routeCommentForm(): array {
        if (!$this->routeProduct() instanceof Product) {
            return [];
        }
        $comments = self::getTheme()->getConfiguration()->getForms()->getComments();
        $anonymousRating = $comments && $comments->getAnonymousRatingEnabled();
        return [
            'action'      => RoutePaths::getPath(InternalProduct::ADD_COMMENT),
            'canComment'  => $anonymousRating || Utils::isSessionLoggedIn(),
        ];
    }

}
