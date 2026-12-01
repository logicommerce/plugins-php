<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Enums;

use SDK\Core\Enums\Enum;

/**
 * Twig data keys MagicFront exposes to templates.
 *
 * Centralising the strings here means a typo on either side — PHP setter
 * (Controller::setDataValue / Environment::addGlobal) or Twig consumer —
 * fails loud instead of silently making the variable null.
 *
 * Naming follows fwk's `FWK\Enums\ControllerData` pattern: PascalCase constant,
 * camelCase value.
 *
 * @package Plugins\ComLogicommerceMagicfront\Enums
 */
abstract class MagicfrontControllerData extends Enum {

    public const PAGE                 = 'page';

    /**
     * The page's chrome doc-id refs `{header:<id>, footer:<id>}` — the chrome docs THIS
     * page points at (its own forks, or the shared defaults). Read by TwigInitializer to
     * fetch the chrome tree by id; empty/missing kinds fall back to the commerce defaults.
     */
    public const PAGE_CHROME          = 'pageChrome';

    public const WIDGET_TEMPLATE_LIST = 'widgetTemplateList';

    public const WIDGET_TYPES         = 'widgetTypes';

    /** Page-level shared-data container passed to every widget as `shared` (data FWK globals lack:
     *  countries/countryNames/locationData/companyRoles/customTags). Assembled by the providers. */
    public const SHARED               = 'mffShared';

    /** The header, footer and panels' `shared` when one of their templates reads a costly key the page's own
     *  templates did not (#4251): {@see self::SHARED} plus that key. Absent otherwise: they get {@see self::SHARED}. */
    public const CHROME_SHARED        = 'mffChromeShared';

    /** True when the render is a Studio DOCUMENT (one store widget, `mff_store_widget`), not a page: the
     *  layout drops the chrome and paints the widget alone ({@see \Plugins\ComLogicommerceMagicfront\Core\Twig\TwigInitializer}). */
    public const STUDIO_DOCUMENT      = 'mffStudioDocument';
    /** Placement of the Studio document's widget (BLOCK | SECTION); empty outside the Studio. */
    public const STUDIO_PLACEMENT     = 'mffStudioPlacement';

    public const ASSETS_URL      = 'mffAssetsUrl';
    public const CANVAS_MODE     = 'mffCanvasMode';
    public const PREVIEW_MODE    = 'mffPreviewMode';
    public const SHOW_ASSETS     = 'mffShowAssets';
    public const CUSTOM_CSS      = 'mffCustomCss';
    public const CUSTOM_JS       = 'mffCustomJs';
    public const OVERRIDE_HEADER = 'mffOverrideHeader';
    public const OVERRIDE_FOOTER = 'mffOverrideFooter';
    /**
     * El `ChromeKind->value` del panel al que se acota el render (`?mff_chrome_only=`), o null en un
     * render normal. El layout lo usa para no emitir los paneles dos veces.
     */
    public const PANEL_ONLY      = 'mffPanelOnly';

    public const HEADER_PAGES         = 'mffHeaderPages';
    public const HEADER_TEMPLATE_LIST = 'mffHeaderTemplateList';
    public const HEADER_CSS           = 'mffHeaderCss';
    public const HEADER_JS            = 'mffHeaderJs';
    public const FOOTER_PAGES         = 'mffFooterPages';
    public const FOOTER_TEMPLATE_LIST = 'mffFooterTemplateList';
    public const FOOTER_CSS           = 'mffFooterCss';
    public const FOOTER_JS            = 'mffFooterJs';

    public const ACCOUNT_PANEL_PAGES         = 'mffAccountPanelPages';
    public const ACCOUNT_PANEL_TEMPLATE_LIST = 'mffAccountPanelTemplateList';
    public const ACCOUNT_PANEL_CSS           = 'mffAccountPanelCss';
    public const ACCOUNT_PANEL_JS            = 'mffAccountPanelJs';
    public const BASKET_PANEL_PAGES          = 'mffBasketPanelPages';
    public const BASKET_PANEL_TEMPLATE_LIST  = 'mffBasketPanelTemplateList';
    public const BASKET_PANEL_CSS            = 'mffBasketPanelCss';
    public const BASKET_PANEL_JS             = 'mffBasketPanelJs';
    public const MOBILE_MENU_PANEL_PAGES         = 'mffMobileMenuPanelPages';
    public const MOBILE_MENU_PANEL_TEMPLATE_LIST = 'mffMobileMenuPanelTemplateList';
    public const MOBILE_MENU_PANEL_CSS           = 'mffMobileMenuPanelCss';
    public const MOBILE_MENU_PANEL_JS            = 'mffMobileMenuPanelJs';
    public const CATEGORY_DROPDOWN_PAGES         = 'mffCategoryDropdownPages';
    public const CATEGORY_DROPDOWN_TEMPLATE_LIST = 'mffCategoryDropdownTemplateList';
    public const CATEGORY_DROPDOWN_CSS           = 'mffCategoryDropdownCss';
    public const CATEGORY_DROPDOWN_JS            = 'mffCategoryDropdownJs';
    /** True when this document carries the category dropdown panel: categoryMenu@3's bar then opens it instead of painting
     *  its own dropdown inside each category (it reads it with `is defined`, so an older plugin keeps the inline one). */
    public const CATEGORY_DROPDOWN_ON            = 'mffCategoryDropdownOn';
    /** What this plugin can paint that an older one could not ({@see PluginCapability::declared()}), only in the editor:
     *  the `content` of `<meta name="mff-plugin-capabilities">`, which tells the editor what to offer for this store. */
    public const PLUGIN_CAPABILITIES             = 'mffPluginCapabilities';
    /** True only in the editor and when the store requires signing in to browse ({@see \Plugins\ComLogicommerceMagicfront\Core\Resources\VisitorSession::loginRequired()}):
     *  `<meta name="mff-login-required">`, which tells the editor that a visitor never sees the «Sin sesión» screens (D7-d). */
    public const LOGIN_REQUIRED                  = 'mffLoginRequired';

    /** Public key of the store's captcha plugin, for the storefront's reCAPTCHA loader ('' = no captcha, or the canvas). */
    public const CAPTCHA_SITE_KEY                = 'mffCaptchaSiteKey';

    /** Globals emitted by {@see \Plugins\ComLogicommerceMagicfront\Core\Twig\ContextBuilder::toGlobals()}. */
    public const CONTEXT_CANVAS_MODE  = 'canvasMode';
    public const CONTEXT_PREVIEW_MODE = 'previewMode';
    public const CONTEXT_CORE_MODE    = 'coreMode';

    /** The article page's visit script (`{url, postId}`, {@see \Plugins\ComLogicommerceMagicfront\Core\Resources\BlogLinks::visitScript()}), absent where it must not count. */
    public const BLOG_VISIT = 'mffBlogVisit';

    /** The article's `BlogPosting` JSON-LD ({@see \Plugins\ComLogicommerceMagicfront\Core\Resources\BlogPostSchema}), '' without one. */
    public const BLOG_POSTING_JSON_LD = 'mffBlogPostingJsonLd';
}
