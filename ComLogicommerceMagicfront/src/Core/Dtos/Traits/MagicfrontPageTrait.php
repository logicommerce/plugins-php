<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Dtos\Traits;

use FWK\Services\Dtos\BundleDefinitionsWithGroupings;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Dtos\Filter\Filter;
use SDK\Dtos\Catalog\Product\Product;

/**
 * Mixes Magicfront-specific fields (moduleSettings, draftId, slotId, slot
 * permissions, related collections) into the plugin Page DTO. See
 * Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Dtos\Traits
 */
trait MagicfrontPageTrait {

    protected array $moduleSettings = [];

    protected ?ElementCollection $products = null;

    /**
     * The category's own facets when the buyer's filter found nothing (`page.categoryFacets`), or null: `products`
     * keeps the facets LogiCommerce trimmed to the result, and the filters widget chooses which to show (#6588).
     */
    protected ?Filter $categoryFacets = null;

    /**
     * True when `products` is MagicFront's sample, put in the editor canvas on a featured-products block with no
     * category (`page.canvasSampleProducts`, #9001): the block says so with an editor note. False everywhere else.
     */
    protected bool $canvasSampleProducts = false;

    /**
     * The single product of a product-detail (ficha) route, attached to EVERY
     * widget page on that route so the product-detail widgets read it as
     * `page.product` (the raw SDK Product DTO) — the singular analogue of
     * `products` (category/related LISTS). Null on non-product routes and in
     * the editor/docker preview → widgets render their inline mock.
     */
    protected ?Product $product = null;

    protected ?ElementCollection $categories = null;

    /**
     * The logged-in account view-model for the account route, attached to EVERY widget page so the
     * accountPage widget reads it as `page.account` ({account:{...}, user:{...}, billingAddresses:[],
     * shippingAddresses:[]}) — the account analogue of `product`/`category`. Empty off the account
     * route / anonymous / in the editor preview → the widget renders its inline mock.
     */
    protected array $account = [];

    /**
     * Per-widget account form bundle attached to each account form widget page (accountRegister /
     * accountEdit), read by the widget templateHtml as `page.accountForm` to render the real FWK
     * form on the storefront. Empty off the account route / in the editor preview.
     */
    protected array $accountForm = [];
    /** Labels/constants the productBundles widget needs for option selectors (Sí/No, upload, date pattern). */
    protected array $bundleLabels = [];

    /** Full product JSON (FWK ProductJsonData shape) for the productAddToCart widget's buyForm data-product. */
    protected array $productJson = [];

    /** Product custom-tag NAMES keyed by pId (the DTO's `customTagValues` carry none) for `mff_product_specs`. */
    protected array $productCustomTags = [];

    /** Login-aware wishlist state for the productAddToCart button ({isLogged, ids}). */
    protected array $wishlist = [];

    /** The route product's related-items GROUPS ({name, products[]}) for the productSiblings widget (`mff_product_siblings`). */
    protected array $productRelatedGroups = [];

    /** Native comment-form wiring for the productComments widget ({action, canComment}). */
    protected array $commentForm = [];

    /** The routed product's approved comments (SDK Comment[]) for the productComments widget list. */
    protected array $comments = [];

    /** Custom tag DEFINITIONS namespaced BY TYPE (`page.customTags.account` = {items:[…]}), or [] otherwise. */
    protected array $customTags = [];

    /**
     * The data widgets' data this request really attached (`page.loadedData` = ['orders', 'addressBook', …]), by the
     * data type ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry}). A piece that must tell «not loaded» (paint
     * nothing in the store, its own example in the canvas) from «loaded and empty» (its empty text) reads this list:
     * `page.loadedData is defined and 'orders' in page.loadedData` (the account pieces, E22). With an older plugin the
     * list does not exist, so the piece paints nothing.
     */
    protected array $loadedData = [];

    /** What was fetched from the store's API for the widgets (`page.service.<key>`), or the editor's sample. */
    protected array $service = [];

    /** The parameters each `page.service.<key>` was asked with (`page.serviceRequest.<key>`), as the API received them. */
    protected array $serviceRequest = [];

    /**
     * Who is looking at the account page in the editor canvas (`page.accountViewer` = {firstName, lastName,
     * account {id, type, name}, salesAgent}, or null for a visit without session), from the sample customer (#4502).
     * Only the canvas sets it, with 'viewer' in {@see self::$loadedData}; the store reads the session.
     */
    protected ?array $accountViewer = null;

    protected array $checkout = [];

    /** The screen key of the checkout page this request paints. */
    protected string $checkoutScreen = '';

    /** The confirmOrder macro arguments of the confirm order page. */
    protected array $confirmOrder = [];

    /** The order of the confirm order page in the basket's shape ({@see \Plugins\ComLogicommerceMagicfront\Core\Checkout\OrderBasket}). */
    protected array $orderBasket = [];

    /** The data of the denied order page ({@see \Plugins\ComLogicommerceMagicfront\Core\Checkout\DeniedOrder::getData()}). */
    protected array $deniedOrder = [];

    /** The visitor's live basket for the basketContent widget (`page.basket` = the SDK Basket serialized as-is: items, totals, basketWarnings, …), or [] otherwise. */
    protected array $basket = [];

    /**
     * The product-detail route's bundle definitions (the singular analogue of `product`), attached
     * to EVERY widget page so the productBundles widget reads it as `page.productBundles`. Null off
     * a product route / in the editor preview → the widget renders its inline mock.
     */
    protected ?BundleDefinitionsWithGroupings $productBundles = null;

    /** Related-products lists keyed by an opaque group id (LC uses the position as key), read by the
     *  productList widget as `page.productRelated[<id>]`. Lets several productList instances on one
     *  page each render a different related group by setting a different id. */
    protected array $productRelated = [];

    /** Single route item — the current blog post / blog category (page.post / page.blogCategory). */
    protected mixed $post = null;

    /** The account record a card's pieces read (page.record): set by mff_api.recordSlotFor around each card. */
    protected mixed $record = null;

    protected mixed $blogCategory = null;

    /** Single route item — the current blog tag (page.blogTag, BLOG_TAG route). */
    protected mixed $blogTag = null;

    /** Single route item — the current blogger/author (page.blogger, BLOG_BLOGGER route). */
    protected mixed $blogger = null;

    /** Commerce blog settings (page.blogSettings — commentsMode / maxIpComments / …). */
    protected mixed $blogSettings = null;

    /** True when the storefront session is a logged user (page.userLogged; gates registered-only comment forms). */
    protected ?bool $userLogged = null;

    /** Blog collections consumed by blog widgets (page.blogPosts / page.blogCategories / page.blogRecentPosts / page.blogTags). */
    protected ?ElementCollection $blogPosts = null;

    protected ?ElementCollection $blogCategories = null;

    protected ?ElementCollection $blogRecentPosts = null;

    protected ?ElementCollection $blogTags = null;

    protected ?ElementCollection $blogComments = null;

    /**
     * The blog data of E31 (#5937, contract `blog-5703/contrato.md` §2). Null = not given — an older plugin, or the
     * piece that reads it is not on the page —, so a piece asks `is not null` and paints what it can without it.
     */
    protected ?array $blogPagination = null;

    /** «Artículos» (blogListing): this instance's posts and what they come from (`{name, url}`); set on the instance only. */
    protected ?ElementCollection $blogArticles = null;

    protected ?array $blogArticlesSource = null;

    protected ?string $blogQuery = null;

    /** `{fromDate, toDate}` of the archive month being listed, or null. */
    protected ?array $blogDateRange = null;

    protected ?string $blogHomeUrl = null;

    /** `[{year, month, url}]`, the months with posts, newest first. */
    protected ?array $blogArchive = null;

    protected ?ElementCollection $blogBloggers = null;

    /** The post's related posts (BlogPost[]) and products (Product[]). */
    protected ?array $blogRelatedPosts = null;

    protected ?array $blogRelatedProducts = null;

    /** Where and how the post's comment form posts (`{action, postId, captcha, commentsMode, requiresLogin}`). */
    protected ?array $blogCommentForm = null;

    /** The post's action routes (`{rateUrl, likeUrl, dislikeUrl, hitUrl, commentsUrl}`). */
    protected ?array $blogPostActions = null;

    /** The subtitles of the post's text (`[{level, id, text}]`, {@see \Plugins\ComLogicommerceMagicfront\Core\Resources\BlogPostToc}). */
    protected ?array $postToc = null;

    /**
     * Single category exposed as page.category: the raw SDK Category on a catalog category-detail
     * route, or the blog category on a blog route (entityName-bound headings). Null off both / in
     * the editor preview → widgets render their inline mock. Its product LIST goes to page.products.
     */
    protected mixed $category = null;

    /** Ordered breadcrumb crumbs exposed as page.breadcrumb ([{label,url}]; catalog adds `current`). */
    protected array $breadcrumb = [];
    protected string $draftId = "";

    /** Template lookup key (version wire key); empty → {@see getTemplateKey()} falls back to customType. */
    protected string $templateKey = "";

    protected ?string $slotId = null;

    /** Per-widget write revision from the Magic Front API (null = legacy). */
    protected ?int $widgetRevision = null;

    protected ?array $slotPermissions = null;

    /** Widget types of every ancestor, root first, so a widget can adapt to the container it was dropped in. */
    protected array $ancestorTypes = [];

    /** The top-level widgets of the document this widget was read in, so a widget can read a sibling's data. */
    protected array $documentPages = [];

    /** Free container flag from the Magic Front API (template acceptsChildren); the macro emits data-mff-container. */
    protected ?bool $acceptsChildren = null;

    /** The template declares childStructure or slots (instance CSS scoped with :not()); the macro emits data-mff-scoped. */
    protected ?bool $scoped = null;

    /** Role of the node in a store-widget instance (locked | exposed | slot); null outside one. */
    protected ?string $storeRole = null;

    /** True on the ROOT of a store-widget instance (the API sent storeWidgetRef). */
    protected bool $storeRoot = false;

    /**
     * dcsapi-set flag: true when the widget instance was auto-generated by
     * a parent template's childStructure (e.g. a per-item loop), false for
     * normal user-placed widgets, null when the API omitted it.
     * Used to distinguish slot pseudo-widgets from real widget templates —
     * critical now that merchant-created templates also have UUID ids and
     * the old "id matches UUID" heuristic no longer holds.
     */
    protected ?bool $autoGenerated = null;

    public function getAutoGenerated(): ?bool {
        return $this->autoGenerated;
    }

    /**
     * True for childStructure pseudo-widgets — auto-generated AND occupying
     * no typed slot. Mirrors {@see \Plugins\ComLogicommerceMagicfront\Dtos\Widgets\WidgetInstance::isChildStructurePseudo()}
     * so collectors / CSS scope resolution work uniformly on both DTOs.
     */
    public function isChildStructurePseudo(): bool {
        return $this->autoGenerated === true && ($this->slotId === null || $this->slotId === '');
    }

    /**
     * Devuelve los settings del módulo.
     * Primero intenta usar moduleSettings directo, si está vacío extrae de customTagValues.
     */
    public function getModuleSettings(): array {
        if (count($this->moduleSettings) > 0) {
            return $this->moduleSettings;
        }

        // Fallback: extraer TODOS los customTagValues a moduleSettings
        foreach ($this->customTagValues ?? [] as $tag) {
            $pId = $tag->getCustomTagPId();
            if (!empty($pId)) {
                $this->moduleSettings[$pId] = $tag->getValue();
            }
        }
        return $this->moduleSettings;
    }

    /**
     * Devuelve los settings del módulo (lc-*).
     */
    public function getProducts(): ?ElementCollection {
        return $this->products;
    }

    public function setProducts(?ElementCollection $products): void {
        $this->products = $products;
    }

    public function getCategoryFacets(): ?Filter {
        return $this->categoryFacets;
    }

    public function setCategoryFacets(?Filter $categoryFacets): void {
        $this->categoryFacets = $categoryFacets;
    }

    public function getCanvasSampleProducts(): bool {
        return $this->canvasSampleProducts;
    }

    public function setCanvasSampleProducts(bool $canvasSampleProducts): void {
        $this->canvasSampleProducts = $canvasSampleProducts;
    }

    /** The route's product-detail product (raw SDK Product), or null off a product route. */
    public function getProduct(): ?Product {
        return $this->product;
    }

    public function setProduct(?Product $product): void {
        $this->product = $product;
    }

    /** The route's breadcrumb trail exposed as page.breadcrumb, or [] off any route. */
    public function getBreadcrumb(): array {
        return $this->breadcrumb;
    }

    public function setBreadcrumb(array $breadcrumb): void {
        $this->breadcrumb = $breadcrumb;
    }

    /** The logged-in account view-model for the accountPage widget (`page.account`), or [] off the account route. */
    public function getAccount(): array {
        return $this->account;
    }

    public function setAccount(array $account): void {
        $this->account = $account;
    }

    /** The per-widget account form bundle for this account form widget (`page.accountForm`), or [] otherwise. */
    public function getAccountForm(): array {
        return $this->accountForm;
    }

    public function setAccountForm(array $accountForm): void {
        $this->accountForm = $accountForm;
    }

    /** Labels/constants for the productBundles option selectors, or [] off a product route. */
    public function getBundleLabels(): array {
        return $this->bundleLabels;
    }

    public function setBundleLabels(array $bundleLabels): void {
        $this->bundleLabels = $bundleLabels;
    }

    /** Full product JSON for the productAddToCart buyForm, or [] off a product route. */
    public function getProductJson(): array {
        return $this->productJson;
    }

    public function setProductJson(array $productJson): void {
        $this->productJson = $productJson;
    }

    /** Custom-tag names by pId for the product specs, or [] off a product route. */
    public function getProductCustomTags(): array {
        return $this->productCustomTags;
    }

    public function setProductCustomTags(array $productCustomTags): void {
        $this->productCustomTags = $productCustomTags;
    }

    /** The product's related-items groups ({name, products[]}), or [] off a product route. */
    public function getProductRelatedGroups(): array {
        return $this->productRelatedGroups;
    }

    public function setProductRelatedGroups(array $productRelatedGroups): void {
        $this->productRelatedGroups = $productRelatedGroups;
    }

    /** Login-aware wishlist state for the productAddToCart button, or [] off a product route. */
    public function getWishlist(): array {
        return $this->wishlist;
    }

    public function setWishlist(array $wishlist): void {
        $this->wishlist = $wishlist;
    }

    /** Native comment-form wiring for the productComments widget, or [] off a product route. */
    public function getCommentForm(): array {
        return $this->commentForm;
    }

    public function setCommentForm(array $commentForm): void {
        $this->commentForm = $commentForm;
    }

    /** The routed product's approved comments for the productComments widget, or [] off a product route. */
    public function getComments(): array {
        return $this->comments;
    }

    public function setComments(array $comments): void {
        $this->comments = $comments;
    }

    /** @return string[] the data types this request really attached ({@see self::$loadedData}). */
    public function getLoadedData(): array {
        return array_keys($this->loadedData);
    }

    /** Marks $type's data as attached in this request. */
    public function addLoadedData(string $type): void {
        $this->loadedData[$type] = true;
    }

    /** @return array what was fetched from the store's API for this render ({@see self::$service}), by key. */
    public function getService(): array {
        return $this->service;
    }

    /** Adds $values (key => data) to {@see self::$service}. */
    public function addService(array $values): void {
        $this->service = array_merge($this->service, $values);
    }

    /** @return array the parameters each key of {@see self::$service} was asked with, by key. */
    public function getServiceRequest(): array {
        return $this->serviceRequest;
    }

    /** Adds $values (key => parameters) to {@see self::$serviceRequest}. */
    public function addServiceRequest(array $values): void {
        $this->serviceRequest = array_merge($this->serviceRequest, $values);
    }

    /** Who is looking at the account page in the canvas ({@see self::$accountViewer}), or null. */
    public function getAccountViewer(): ?array {
        return $this->accountViewer;
    }

    public function setAccountViewer(?array $accountViewer): void {
        $this->accountViewer = $accountViewer;
    }



    public function getCheckout(): array {
        return $this->checkout;
    }

    public function setCheckout(array $checkout): void {
        $this->checkout = $checkout;
    }

    public function getCheckoutScreen(): string {
        return $this->checkoutScreen;
    }

    public function setCheckoutScreen(string $checkoutScreen): void {
        $this->checkoutScreen = $checkoutScreen;
    }

    public function getConfirmOrder(): array {
        return $this->confirmOrder;
    }

    public function setConfirmOrder(array $confirmOrder): void {
        $this->confirmOrder = $confirmOrder;
    }

    public function getOrderBasket(): array {
        return $this->orderBasket;
    }

    public function setOrderBasket(array $orderBasket): void {
        $this->orderBasket = $orderBasket;
    }

    public function getDeniedOrder(): array {
        return $this->deniedOrder;
    }

    public function setDeniedOrder(array $deniedOrder): void {
        $this->deniedOrder = $deniedOrder;
    }

















    public function getBasket(): array {
        return $this->basket;
    }

    public function setBasket(array $basket): void {
        $this->basket = $basket;
    }

















    /**
     * Custom tag DEFINITIONS, namespaced by {@see \SDK\Enums\CustomTagType} in lowerCamel:
     * `page.customTags.account` today, with room for `order` / `product` / `category` / `page` /
     * `registeredUser` as providers for those types appear — one namespace instead of a new
     * top-level `page.*` key per type.
     *
     * `account` holds what fwk fetches under its misleading `userCustomTags` key: the parameters
     * group {@see \SDK\Services\Parameters\Groups\User\UserCustomTagsParametersGroup} pins
     * `CustomTagType::ACCOUNT`.
     *
     * @return array
     */
    public function getCustomTags(): array {
        return $this->customTags;
    }

    /**
     * Merges the given type buckets in rather than replacing, so providers for different custom-tag
     * types can each attach their own without clobbering the others.
     *
     * @param array $customTags
     */
    public function setCustomTags(array $customTags): void {
        $this->customTags = array_replace($this->customTags, $customTags);
    }























    /** The route's product bundle definitions, or null off a product route. */
    public function getProductBundles(): ?BundleDefinitionsWithGroupings {
        return $this->productBundles;
    }

    public function setProductBundles(?BundleDefinitionsWithGroupings $productBundles): void {
        $this->productBundles = $productBundles;
    }

    public function getProductRelated(): array {
        return $this->productRelated;
    }

    public function setProductRelated(array $productRelated): void {
        $this->productRelated = $productRelated;
    }

    public function getCategories(): ?ElementCollection {
        return $this->categories;
    }

    public function setCategories(?ElementCollection $categories): void {
        $this->categories = $categories;
    }

    public function getPost(): mixed {
        return $this->post;
    }

    public function setPost(mixed $post): void {
        $this->post = $post;
    }

    public function getRecord(): mixed {
        return $this->record;
    }

    public function setRecord(mixed $record): void {
        $this->record = $record;
    }

    public function getBlogCategory(): mixed {
        return $this->blogCategory;
    }

    public function setBlogCategory(mixed $blogCategory): void {
        $this->blogCategory = $blogCategory;
    }

    public function getBlogTag(): mixed {
        return $this->blogTag;
    }

    public function setBlogTag(mixed $blogTag): void {
        $this->blogTag = $blogTag;
    }

    public function getBlogger(): mixed {
        return $this->blogger;
    }

    public function setBlogger(mixed $blogger): void {
        $this->blogger = $blogger;
    }

    public function getBlogSettings(): mixed {
        return $this->blogSettings;
    }

    public function setBlogSettings(mixed $blogSettings): void {
        $this->blogSettings = $blogSettings;
    }

    public function getUserLogged(): ?bool {
        return $this->userLogged;
    }

    public function setUserLogged(?bool $userLogged): void {
        $this->userLogged = $userLogged;
    }

    public function getBlogPosts(): ?ElementCollection {
        return $this->blogPosts;
    }

    public function setBlogPosts(?ElementCollection $blogPosts): void {
        $this->blogPosts = $blogPosts;
    }

    public function getBlogCategories(): ?ElementCollection {
        return $this->blogCategories;
    }

    public function setBlogCategories(?ElementCollection $blogCategories): void {
        $this->blogCategories = $blogCategories;
    }

    public function getBlogRecentPosts(): ?ElementCollection {
        return $this->blogRecentPosts;
    }

    public function setBlogRecentPosts(?ElementCollection $blogRecentPosts): void {
        $this->blogRecentPosts = $blogRecentPosts;
    }

    public function getBlogTags(): ?ElementCollection {
        return $this->blogTags;
    }

    public function setBlogTags(?ElementCollection $blogTags): void {
        $this->blogTags = $blogTags;
    }

    public function getBlogComments(): ?ElementCollection {
        return $this->blogComments;
    }

    public function setBlogComments(?ElementCollection $blogComments): void {
        $this->blogComments = $blogComments;
    }

    public function getBlogPagination(): ?array {
        return $this->blogPagination;
    }

    public function setBlogPagination(?array $blogPagination): void {
        $this->blogPagination = $blogPagination;
    }

    public function getBlogArticles(): ?ElementCollection {
        return $this->blogArticles;
    }

    public function setBlogArticles(?ElementCollection $blogArticles): void {
        $this->blogArticles = $blogArticles;
    }

    public function getBlogArticlesSource(): ?array {
        return $this->blogArticlesSource;
    }

    public function setBlogArticlesSource(?array $blogArticlesSource): void {
        $this->blogArticlesSource = $blogArticlesSource;
    }

    public function getBlogQuery(): ?string {
        return $this->blogQuery;
    }

    public function setBlogQuery(?string $blogQuery): void {
        $this->blogQuery = $blogQuery;
    }

    public function getBlogDateRange(): ?array {
        return $this->blogDateRange;
    }

    public function setBlogDateRange(?array $blogDateRange): void {
        $this->blogDateRange = $blogDateRange;
    }

    public function getBlogHomeUrl(): ?string {
        return $this->blogHomeUrl;
    }

    public function setBlogHomeUrl(?string $blogHomeUrl): void {
        $this->blogHomeUrl = $blogHomeUrl;
    }

    public function getBlogArchive(): ?array {
        return $this->blogArchive;
    }

    public function setBlogArchive(?array $blogArchive): void {
        $this->blogArchive = $blogArchive;
    }

    public function getBlogBloggers(): ?ElementCollection {
        return $this->blogBloggers;
    }

    public function setBlogBloggers(?ElementCollection $blogBloggers): void {
        $this->blogBloggers = $blogBloggers;
    }

    public function getBlogRelatedPosts(): ?array {
        return $this->blogRelatedPosts;
    }

    public function setBlogRelatedPosts(?array $blogRelatedPosts): void {
        $this->blogRelatedPosts = $blogRelatedPosts;
    }

    public function getBlogRelatedProducts(): ?array {
        return $this->blogRelatedProducts;
    }

    public function setBlogRelatedProducts(?array $blogRelatedProducts): void {
        $this->blogRelatedProducts = $blogRelatedProducts;
    }

    public function getBlogCommentForm(): ?array {
        return $this->blogCommentForm;
    }

    public function setBlogCommentForm(?array $blogCommentForm): void {
        $this->blogCommentForm = $blogCommentForm;
    }

    public function getBlogPostActions(): ?array {
        return $this->blogPostActions;
    }

    public function setBlogPostActions(?array $blogPostActions): void {
        $this->blogPostActions = $blogPostActions;
    }

    public function getPostToc(): ?array {
        return $this->postToc;
    }

    public function setPostToc(?array $postToc): void {
        $this->postToc = $postToc;
    }

    public function getCategory(): mixed {
        return $this->category;
    }

    public function setCategory(mixed $category): void {
        $this->category = $category;
    }

    public function setFWKSubpages(array $subpages): void {
        $this->subpages = $subpages;
    }

    /**
     * Override SDK Page::setSubpages so that constructor roundtrips (via toArray →
     * new Page($array), triggered by FillFromParentTrait::fillFromParentCollection
     * in PageRelationResolver) preserve the plugin Page class. The SDK default
     * rehydrates children through PageFactory, which returns SDK Page instances
     * lacking MagicfrontPageTrait — i.e. slotId, slotPermissions, moduleSettings
     * and draftId would silently drop on every roundtrip.
     *
     * Input may be a mix of plugin Pages (already hydrated), arrays (serialized
     * form emerging from toArray), or SDK Pages (upgraded in place). All three
     * are normalized to plugin Page so getSlotId/getSlotPermissions keep working
     * through the whole resolution chain.
     */
    protected function setSubpages(array $subpages): void {
        $items = [];
        $pluginPageClass = \Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page::class;
        foreach ($subpages as $sp) {
            if ($sp instanceof $pluginPageClass) {
                $items[] = $sp;
            } elseif (is_array($sp)) {
                $items[] = new $pluginPageClass($sp);
            } elseif (is_object($sp) && method_exists($sp, 'toArray')) {
                $items[] = new $pluginPageClass($sp->toArray());
            }
        }
        $this->subpages = $items;
    }

    public function setDraftId(string $draftId): void {
        $this->draftId = $draftId;
    }

    public function setWidgetRevision(?int $widgetRevision): void {
        $this->widgetRevision = $widgetRevision;
    }

    public function getWidgetRevision(): ?int {
        return $this->widgetRevision;
    }

    public function getDraftId(): string {
        return $this->draftId;
    }

    public function setTemplateKey(string $templateKey): void {
        $this->templateKey = $templateKey;
    }

    public function getTemplateKey(): string {
        return $this->templateKey !== '' ? $this->templateKey : $this->getCustomType();
    }

    public function setSlotId(?string $slotId): void {
        $this->slotId = $slotId;
    }

    public function getSlotId(): ?string {
        return $this->slotId;
    }

    public function setSlotPermissions(?array $permissions): void {
        $this->slotPermissions = $permissions;
    }

    public function getSlotPermissions(): ?array {
        return $this->slotPermissions;
    }

    public function setAncestorTypes(array $ancestorTypes): void {
        $this->ancestorTypes = $ancestorTypes;
    }

    public function getAncestorTypes(): array {
        return $this->ancestorTypes;
    }

    public function setDocumentPages(array $documentPages): void {
        $this->documentPages = $documentPages;
    }

    public function getDocumentPages(): array {
        return $this->documentPages;
    }

    public function setAcceptsChildren(?bool $acceptsChildren): void {
        $this->acceptsChildren = $acceptsChildren;
    }

    public function getAcceptsChildren(): ?bool {
        return $this->acceptsChildren;
    }

    public function setScoped(?bool $scoped): void {
        $this->scoped = $scoped;
    }

    public function getScoped(): ?bool {
        return $this->scoped;
    }

    public function setStoreRole(?string $storeRole): void {
        $this->storeRole = $storeRole;
    }

    public function getStoreRole(): ?string {
        return $this->storeRole;
    }

    public function setStoreRoot(bool $storeRoot): void {
        $this->storeRoot = $storeRoot;
    }

    public function getStoreRoot(): bool {
        return $this->storeRoot;
    }
}
