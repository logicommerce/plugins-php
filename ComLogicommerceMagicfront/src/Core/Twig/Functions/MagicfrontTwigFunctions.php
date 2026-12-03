<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig\Functions;

use FWK\Core\Resources\Language;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Core\Resources\Utils;
use FWK\Enums\LanguageLabels;
use FWK\Enums\Services;
use SDK\Enums\PluginConnectorType;
use SDK\Services\Parameters\Groups\PluginConnectorTypeParametersGroup;
use Plugins\ComLogicommerceMagicfront\Core\Twig\ContextBuilder;
use Plugins\ComLogicommerceMagicfront\Core\Twig\WidgetApi;
use Plugins\ComLogicommerceMagicfront\Core\Twig\WidgetTemplateRenderer;
use Twig\Environment;
use Twig\Markup;
use Twig\TwigFunction;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RenderMode;

/**
 * Twig functions exposed to widget templates. Mirrors fwk's
 * {@see \FWK\Twig\Functions\TwigFunctionsCore} structure: one private static
 * factory per function. New function = factory + list in {@see self::all()}.
 *
 * `registerLateBinding` exists because fwk's `$coreTwig` is locked by the time
 * controller hooks fire; `registerUndefinedFunctionCallback` is the only API
 * that bypasses the init lock.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig\Functions
 */
class MagicfrontTwigFunctions {

    private const EDITOR_NOTE_DEFAULT_LANGUAGE = 'en';

    /** The function that hands a template the store's categories. */
    private const GET_CATEGORIES = 'mff_getCategories';

    /** Whether this request painted the category dropdown panel ({@see setCategoryDropdownOn()}). */
    private static bool $categoryDropdownOn = false;

    public static function addFunctions(Environment $twig, ContextBuilder $ctx): void {
        foreach (self::all($ctx) as $function) {
            $twig->addFunction($function);
        }
    }

    public static function registerLateBinding(Environment $twig, ContextBuilder $ctx): void {
        $byName = [];
        foreach (self::all($ctx) as $function) {
            $byName[$function->getName()] = $function;
        }
        $twig->registerUndefinedFunctionCallback(
            static fn(string $name): TwigFunction|false => $byName[$name] ?? false
        );
    }

    /** @return TwigFunction[] */
    private static function all(ContextBuilder $ctx): array {
        return [
            ...MagicfrontProductFunctions::all($ctx),
            self::mffPrice($ctx),
            self::mffGetLanguages($ctx),
            self::mffGetMoney($ctx),
            self::mffGetCategories($ctx),
            self::mffWidgetSlot(),
            self::mffWidgetSlotFor(),
            self::mffRepeatIndex(),
            self::mffRenderWidget(),
            self::mffGetAccount(),
            self::mffPreviewMode($ctx),
            self::mffIsCanvasMode($ctx),
            self::mffIsSheetMode(),
            self::mffLabel(),
            self::mffWidgetApi(),
            self::mffEditorNote(),
            self::mffCategoryDropdownOn(),
        ];
    }

    /**
     * Says that the category dropdown panel (categoryDropdown@1) is in this document: ChromeGlobals when it adds the
     * panel to the page, GetWidgetHandler when a widget refreshed alone sits next to it.
     */
    public static function setCategoryDropdownOn(bool $on): void {
        self::$categoryDropdownOn = $on;
    }

    public static function categoryDropdownOn(): bool {
        return self::$categoryDropdownOn;
    }

    /**
     * `mff_category_dropdown_on()` → whether categoryMenu@3 opens the category dropdown panel (true) or keeps the
     * dropdown inside each category. A function, not a global: widgets paint in FWK's core environment, which is locked
     * when the chrome is added, so the `mffCategoryDropdownOn` global of the main environment never reached them and the
     * menu always painted its own dropdown. The widgets macro hands its value to every widget as `mffCategoryDropdownOn`.
     */
    private static function mffCategoryDropdownOn(): TwigFunction {
        return new TwigFunction('mff_category_dropdown_on', static fn(): bool => self::$categoryDropdownOn);
    }

    /** `mff_editor_note('sizeGuideWindow')` → a notice the EDITOR shows the merchant (never the shop), in the language
     *  being edited (the session's; English where there is no session, as in the docker renderer). Editor notices are
     *  not content: a property with an English seed showed the merchant developer text in the wrong language. */
    private static function mffEditorNote(): TwigFunction {
        return new TwigFunction('mff_editor_note', static fn(string $key): string => self::editorNote($key));
    }

    /** The editor notices by key, in es / ca / en; {@see editorNote} picks the language. */
    private const EDITOR_NOTES = [
        'sizeGuideWindow' => [
            'es' => 'Ventana de la guía de tallas (solo en el editor): haz clic para abrirla y editar su contenido.',
            'ca' => "Finestra de la guia de talles (només a l'editor): fes clic per obrir-la i editar-ne el contingut.",
            'en' => 'Size guide window (editor only): click to open it and edit its content.',
        ],
        // A featured-products block with no category in the canvas paints the sample's products without photos (#9001):
        // the note says why, and what makes the shop's own products show.
        'sampleProductsNoCategory' => [
            'es' => 'Productos de muestra (solo en el editor): elige una categoría para que salgan tus productos.',
            'ca' => "Productes de mostra (només a l'editor): tria una categoria perquè hi surtin els teus productes.",
            'en' => 'Sample products (editor only): choose a category to show your products.',
        ],
        // The stock alert of a product sheet while it does not show in the shop (#1148): the merchant sees it dimmed to
        // style it, and without a word it looked like a broken form.
        'stockAlertHidden' => [
            'es' => 'Aviso de «sin stock» (solo en el editor): en la tienda aparece cuando la opción elegida está agotada. Ahora mismo no se ve.',
            'ca' => "Avís de «sense estoc» (només a l'editor): a la botiga apareix quan l'opció triada està exhaurida. Ara mateix no es veu.",
            'en' => 'Out-of-stock notice (editor only): the shop shows it when the chosen option is sold out. It is hidden right now.',
        ],
        // The sample «Sold out · no alerts» (mffStockAlerts: false): a sold-out option for which LogiCommerce offers no
        // alert. It used to say the shop had stock alerts turned off, a theme switch that no longer counts (#7258).
        'stockAlertsDisabled' => [
            'es' => 'Aviso de «sin stock» (solo en el editor): LogiCommerce no ofrece el aviso para esta opción agotada, así que en la tienda queda oculto.',
            'ca' => "Avís de «sense estoc» (només a l'editor): LogiCommerce no ofereix l'avís per a aquesta opció exhaurida, així que a la botiga queda amagat.",
            'en' => 'Out-of-stock notice (editor only): LogiCommerce does not offer the alert for this sold-out option, so it stays hidden in the shop.',
        ],
        // A newsletter sign-up in a shop with no mailing system connected (#2167): every address is rejected and
        // nothing told the merchant why.
        'newsletterUnavailable' => [
            'es' => 'Suscripción a la newsletter (solo en el editor): tu tienda no tiene conectado ningún sistema de mailing, así que nadie puede darse de alta. Conecta uno en los complementos de LogiCommerce.',
            'ca' => "Subscripció al butlletí (només a l'editor): la teva botiga no té connectat cap sistema de mailing, així que ningú no s'hi pot donar d'alta. Connecta'n un als complements de LogiCommerce.",
            'en' => 'Newsletter sign-up (editor only): your shop has no mailing system connected, so nobody can sign up. Connect one in the LogiCommerce plugins.',
        ],
        // The sign-in connector pieces in the canvas (#19 of the account audit): the canvas gets the connectors that are
        // on in the store, so a piece whose connector is off says so instead of drawing a button the shop will not show.
        'oauthOffGoogle' => [
            'es' => 'Acceso con Google (solo en el editor): no está activo en tu tienda, así que este botón no se verá. Actívalo en los complementos de LogiCommerce.',
            'ca' => "Accés amb Google (només a l'editor): no està actiu a la teva botiga, així que aquest botó no es veurà. Activa'l als complements de LogiCommerce.",
            'en' => 'Google sign-in (editor only): it is not on in your shop, so this button will not show. Turn it on in the LogiCommerce plugins.',
        ],
        'oauthOffFacebook' => [
            'es' => 'Acceso con Facebook (solo en el editor): no está activo en tu tienda, así que este botón no se verá. Actívalo en los complementos de LogiCommerce.',
            'ca' => "Accés amb Facebook (només a l'editor): no està actiu a la teva botiga, així que aquest botó no es veurà. Activa'l als complements de LogiCommerce.",
            'en' => 'Facebook sign-in (editor only): it is not on in your shop, so this button will not show. Turn it on in the LogiCommerce plugins.',
        ],
        'oauthNoneOn' => [
            'es' => 'Acceso con redes (solo en el editor): tu tienda no tiene activo ningún acceso con redes sociales, así que aquí no se verá nada. Actívalos en los complementos de LogiCommerce.',
            'ca' => "Accés amb xarxes (només a l'editor): la teva botiga no té actiu cap accés amb xarxes socials, així que aquí no es veurà res. Activa'ls als complements de LogiCommerce.",
            'en' => 'Social sign-in (editor only): your shop has no social sign-in on, so nothing will show here. Turn them on in the LogiCommerce plugins.',
        ],
        // The canvas copy of a connector's button where the store's own twig cannot paint it (the preview renderer, an
        // older plugin): the button's text in the language being edited, as the shop says it.
        'oauthCopyGoogle' => [
            'es' => 'Iniciar sesión con Google',
            'ca' => 'Inicia sessió amb Google',
            'en' => 'Login with Google',
        ],
        'oauthCopyFacebook' => [
            'es' => 'Iniciar sesión con Facebook',
            'ca' => 'Inicia sessió amb Facebook',
            'en' => 'Login with Facebook',
        ],
        // An account link or button whose destination this store has no page for (accountMenuLink@2, button@4 «Go to an account section»): the shop leaves it out.
        'accountLinkNoRoute' => [
            'es' => 'Enlace sin destino (solo en el editor): tu tienda no tiene esta página, así que en la tienda no se verá. Elige otro destino o escribe una dirección propia.',
            'ca' => "Enllaç sense destí (només a l'editor): la teva botiga no té aquesta pàgina, així que a la botiga no es veurà. Tria un altre destí o escriu una adreça pròpia.",
            'en' => 'Link with no destination (editor only): your shop has no such page, so it will not show in your shop. Pick another destination or type your own address.',
        ],
        // «See order» of orderAction@1 on a page without the order details (decision 12 of 17-11-2026): LogiCommerce's order
        // window is gone, so the shop leaves the piece out; the canvas keeps its place with this note.
        'orderViewNoDetail' => [
            'es' => 'Ver pedido (solo en el editor): abre el detalle del pedido, y esta página no lo tiene, así que en la tienda no se verá. Añade «Pedidos de la cuenta» a la página o elige otra acción.',
            'ca' => "Veure la comanda (només a l'editor): obre el detall de la comanda, i aquesta pàgina no el té, així que a la botiga no es veurà. Afegeix «Comandes del compte» a la pàgina o tria una altra acció.",
            'en' => 'See order (editor only): it opens the order details, and this page has none, so the shop will not show it. Add «Account orders» to the page or pick another action.',
        ],
        // «Approve» / «Reject» of orderAction@1 when the customer simulated in «Who is looking?» cannot approve orders (not a
        // company account): the shop leaves them out for that customer; the card being edited keeps their place with this note.
        'orderApprovalNotCompany' => [
            'es' => 'Aprobar o rechazar (solo en el editor): solo lo ve una cuenta de empresa que aprueba pedidos, y quien mira ahora no lo es. Elige «Empresa» en «¿Quién mira?» para verlo.',
            'ca' => "Aprovar o rebutjar (només a l'editor): només ho veu un compte d'empresa que aprova comandes, i qui hi mira ara no ho és. Tria «Empresa» a «Qui hi mira?» per veure-ho.",
            'en' => 'Approve or reject (editor only): only a company account that approves orders sees it, and whoever is looking now is not one. Pick «Company» in «Who is looking?» to see it.',
        ],
    ];

    /** Whether the shop takes newsletter sign-ups, asked once per request (it is a call to the API). */
    private static ?bool $newsletterAvailable = null;
    private static bool $newsletterAsked = false;

    /** The editor notice `$key` in the language being edited, '' for an unknown key. */
    public static function editorNote(string $key): string {
        if (!isset(self::EDITOR_NOTES[$key])) {
            return '';
        }
        $language = self::sessionLanguage();
        return self::EDITOR_NOTES[$key][$language] ?? self::EDITOR_NOTES[$key][self::EDITOR_NOTE_DEFAULT_LANGUAGE];
    }

    /**
     * `mff_api.newsletterAvailable`: whether the shop has a MAILING_SYSTEM plugin connected — the condition FWK builds
     * its own newsletter form on ({@see \FWK\Core\Form\FormFactory::getNewsletter}); without one, the newsletter
     * endpoint rejects every address (#2167). null where it cannot be known: no FWK (the preview renderer), or the API
     * answered with an error. Asked once per request. Only the answer: what the shopper reads when it is false is the
     * sign-up widget's own text, editable per language (#6590; decision of 09-10).
     */
    public static function newsletterAvailable(): ?bool {
        if (!self::$newsletterAsked) {
            self::$newsletterAsked = true;
            self::$newsletterAvailable = self::askMailingSystem();
        }
        return self::$newsletterAvailable;
    }

    private static function askMailingSystem(): ?bool {
        if (!class_exists(Loader::class) || !class_exists(PluginConnectorTypeParametersGroup::class)) {
            return null;
        }
        try {
            $params = new PluginConnectorTypeParametersGroup();
            $params->setConnectorType(PluginConnectorType::MAILING_SYSTEM);
            $params->setNavigationHash(Session::getInstance()->getNavigationHash());
            $plugins = Loader::service(Services::PLUGIN)->getPlugins($params);
            if ($plugins === null || $plugins->getError() !== null) {
                return null;
            }
            return count($plugins->getItems()) > 0;
        } catch (\Throwable) {
            return null;
        }
    }

    /** The two-letter language of the session — the one being edited, or the shopper's —, English where there is none. */
    private static function sessionLanguage(): string {
        try {
            if (class_exists(Session::class)) {
                $code = Session::getInstance()->getGeneralSettings()->getLanguage();
                if (is_string($code) && $code !== '') {
                    return strtolower(substr($code, 0, 2));
                }
            }
        } catch (\Throwable) {
            // No session: the neutral language.
        }
        return self::EDITOR_NOTE_DEFAULT_LANGUAGE;
    }

    /** `mff_label('ORDER_BY', 'Ordenar por')` → the storefront label named by the FWK LanguageLabels
     *  constant, in the shopper's language (the languageSheet the request already loaded, SITE
     *  overrides included). `fallback` where there is no FWK (the editor's docker renderer) or the key
     *  is unknown / empty. FWK keys only: a SITE key exists only in the commerce repos that declare it.
     *  THE way a widget prints fixed UI text (sort names, filter actions, "Results") that the shopper
     *  must read in their language — a merchant-editable text stays a LOCALIZED property. */
    private static function mffLabel(): TwigFunction {
        return new TwigFunction(
            'mff_label',
            static fn(string $key, string $fallback = ''): string => self::label($key, $fallback),
        );
    }

    /** `mff_widget_api()` → the `mff_api` object the widgets macro hands every widget. The plugin's own macro
     *  calls it, never a widget template: a widget reads the variable, asking `mff_api is defined` first. */
    private static function mffWidgetApi(): TwigFunction {
        return new TwigFunction('mff_widget_api', static fn(Environment $env): WidgetApi => WidgetApi::forEnvironment($env), ['needs_environment' => true]);
    }

    /** The label `mff_label` and `mff_api.label` print (one code for both, see WidgetApi). */
    public static function label(string $key, string $fallback = ''): string {
        if (!class_exists(Language::class) || !class_exists(LanguageLabels::class)) {
            return $fallback;
        }
        $constant = LanguageLabels::class . '::' . $key;
        if (!defined($constant)) {
            return $fallback;
        }
        $value = Language::getInstance()->getLabelValue((string) constant($constant), '');
        return $value !== '' ? $value : $fallback;
    }

    /** `mff_isCanvasMode()` → true ONLY inside the editor canvas (iframe + token). THE mock switch:
     *  widgets render demo data here and nowhere else. Exposed as a FUNCTION (not a global) because
     *  fwk's `$coreTwig` — the env that renders widgets — is locked by the time hooks fire and cannot
     *  take globals; functions bind lazily. */
    private static function mffIsCanvasMode(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            'mff_isCanvasMode',
            static fn(): bool => $ctx->canvasMode,
        );
    }

    /** `mff_isSheetMode()` → a sheet of the editor's canvas view ({@see RenderMode::isSheetMode()}). */
    private static function mffIsSheetMode(): TwigFunction {
        return new TwigFunction(
            'mff_isSheetMode',
            static fn(): bool => RenderMode::isSheetMode(),
        );
    }

    /** `mff_previewMode()` → the canvas OR the standalone preview tab. Superseded by
     *  `mff_isCanvasMode()` and unused by current widgets, but KEPT FOREVER: already-published page
     *  blobs carry templates that call it, and removing it would fail their Twig compile. */
    private static function mffPreviewMode(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            'mff_previewMode',
            static fn(): bool => $ctx->previewMode,
        );
    }

    /** `mff_getAccount()` → minimal session login state for the accountPage state switch.
     *  Anonymous (isLogged false) when no registered session, and also while the account still waits for
     *  its email verification or activation: the store's login form does the same (REGISTERED and no
     *  userWarnings) and LC.LoginForm shows the waiting message from `userWarnings`. Full account DATA is
     *  attached per-route to `page.account` (product/category pattern), not exposed here. */
    private static function mffGetAccount(): TwigFunction {
        return new TwigFunction(
            'mff_getAccount',
            static function (): array {
                $anonymous = ['isLogged' => false, 'nick' => '', 'name' => '', 'image' => '', 'userWarnings' => []];
                if (!class_exists(Session::class)) {
                    return $anonymous;
                }
                $session = Session::getInstance();
                if (!$session->isLogged()) {
                    return $anonymous;
                }
                $userWarnings = class_exists(Utils::class) ? Utils::getUserWarnings() : [];
                if ($userWarnings !== []) {
                    return array_merge($anonymous, ['userWarnings' => array_values(array_map('strval', $userWarnings))]);
                }
                $registeredUser = $session->getBasket()->getRegisteredUser();
                return [
                    'userWarnings' => [],
                    'isLogged' => true,
                    'nick' => $registeredUser?->getUsername() ?? '',
                    'name' => $registeredUser?->getUsername() ?? '',
                    'image' => $registeredUser?->getImage() ?? '',
                ];
            },
        );
    }

    /** `mff_getCategories()` → ContextBuilder's top-categories tree (each with one level of
     *  subcategories). Consumer: the header categoryMenu widget. Empty array when unresolvable
     *  (docker preview / no catalog) → the widget renders its empty-state placeholder. */
    private static function mffGetCategories(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            self::GET_CATEGORIES,
            static fn(): array => $ctx->categories,
        );
    }

    /**
     * Whether any of these templates paints the store's categories ({@see self::mffGetCategories}): the category menu,
     * the pieces of its dropdown, the mobile menu, a featured slider's «Ver todo». A widget painted alone builds them
     * only then ({@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\WidgetTwigRenderingTrait}).
     *
     * @param array<string, string> $templates twig code by template key
     */
    public static function readsCategories(array $templates): bool {
        foreach ($templates as $code) {
            if (preg_match('/\b' . self::GET_CATEGORIES . '\s*\(/', $code) === 1) {
                return true;
            }
        }
        return false;
    }

    /** `mff_getLanguages()` → ContextBuilder's `languages` array. Empty when unresolvable. */
    private static function mffGetLanguages(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            'mff_getLanguages',
            static fn(): array => $ctx->languages,
        );
    }

    /** `mff_getMoney()` → ContextBuilder's `currencies` array. Empty when unresolvable. */
    private static function mffGetMoney(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            'mff_getMoney',
            static fn(): array => $ctx->currencies,
        );
    }

    /**
     * `mff_price(value)` — storefront delegates to fwk's `outputHtmlCurrency` so
     * we never drift from fwk's locale/currency logic; docker preview has no
     * fwk function → bare digits with `¤`.
     */
    private static function mffPrice(ContextBuilder $ctx): TwigFunction {
        return new TwigFunction(
            'mff_price',
            static function (Environment $env, float $value) use ($ctx): Markup {
                $fwk = $env->getFunction('outputHtmlCurrency');
                if ($fwk instanceof TwigFunction) {
                    $out = $fwk->getCallable()($value);
                    return $out instanceof Markup ? $out : new Markup((string) $out, 'UTF-8');
                }
                return new Markup(self::previewPrice($value, self::activeCurrencySymbol($ctx)), 'UTF-8');
            },
            ['needs_environment' => true, 'is_safe' => ['html']]
        );
    }

    /**
     * The active currency's symbol from the context (the docker renderer builds it from the request's currencyCode,
     * EUR by default), or `¤` when the context has none.
     */
    private static function activeCurrencySymbol(ContextBuilder $ctx): string {
        foreach ($ctx->currencies as $currency) {
            if (!empty($currency['isActive']) && is_string($currency['symbol'] ?? null) && $currency['symbol'] !== '') {
                return $currency['symbol'];
            }
        }
        return '¤';
    }

    /** Docker preview fallback — no fwk `outputHtmlCurrency`: the context's active currency symbol. */
    private static function previewPrice(float $value, string $symbol): string {
        $display = number_format($value, 2, ',', '');
        [$int, $dec] = array_pad(explode(',', $display, 2), 2, '');
        return '<span class="price">'
            . '<span class="integerPrice" content="' . number_format($value, 2, '.', '') . '">' . $int . '</span>'
            . ($dec !== '' ? '<span class="decimalPrice">,' . $dec . '</span>' : '')
            . '<span class="currencySymbol">' . htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8') . '</span>'
            . '</span>';
    }

    /**
     * `mff_widget_slot(arg, scope=null)` — renders one slot child as a widget block.
     * String arg → lookup by slotId; Page/array arg → render as slot container. When
     * `scope` (a Page) is given with a string arg, the slotId is resolved inside `scope`'s
     * subpages instead of the template's `page` — this is how a childStructure pseudo's
     * own `childStructure.slots[]` child is rendered from within the parent's
     * `{% for subpage in page.subpages %}` loop (the pseudo is never rendered on its own,
     * so its typed slot child is unreachable via the default `page`-scoped lookup).
     * Needs env+context for recursion into the widget macro.
     */
    private static function mffWidgetSlot(): TwigFunction {
        return new TwigFunction(
            'mff_widget_slot',
            static function (Environment $env, array $context, mixed $arg = null, mixed $scope = null): Markup {
                if (is_string($arg)) {
                    $subPage = $scope !== null
                        ? WidgetSlotRenderer::findSlotById(['page' => $scope], $arg)
                        : WidgetSlotRenderer::findSlotById($context, $arg);
                    if ($subPage === null) {
                        return new Markup('', 'UTF-8');
                    }
                    return new Markup(WidgetSlotRenderer::renderAsWidget($env, $context, $subPage), 'UTF-8');
                }
                if (is_array($arg) || is_object($arg)) {
                    return new Markup(WidgetSlotRenderer::renderSlotContainer($env, $context, $arg), 'UTF-8');
                }
                return new Markup('', 'UTF-8');
            },
            ['needs_environment' => true, 'needs_context' => true, 'is_safe' => ['html']]
        );
    }

    /**
     * `mff_widget_slot_for(slotId, product, index)` — paints the LIST slot `slotId` once for `product`: the
     * composed product card of a listing (`{% for product in products %}…{{ mff_widget_slot_for('card', product,
     * loop.index0) }}…{% endfor %}`). Index 0 is the editable card; index > 0 paints marked copies.
     */
    private static function mffWidgetSlotFor(): TwigFunction {
        return new TwigFunction(
            'mff_widget_slot_for',
            static function (Environment $env, array $context, string $slotId, mixed $product = null, int $index = 0): Markup {
                return new Markup(WidgetSlotRenderer::renderRepeated($env, $context, $slotId, $product, $index), 'UTF-8');
            },
            ['needs_environment' => true, 'needs_context' => true, 'is_safe' => ['html']]
        );
    }

    /** `mff_repeat_index()` — the card index `mff_widget_slot_for` is painting, null outside one. Read by the
     *  widgets macro (copies drop their canvas markers) and by widgets that build HTML ids (suffix per card). */
    private static function mffRepeatIndex(): TwigFunction {
        return new TwigFunction('mff_repeat_index', static fn(): ?int => WidgetSlotRenderer::repeatIndex());
    }

    /** `mff_render_widget(twigCode, vars, type, widgetId)` — the widgets macro renders each widget's own template
     *  through it (sandboxed, WidgetSecurityPolicy) instead of `include(template_from_string(…), sandboxed = true)`,
     *  so a refused or broken template paints an empty marker + one log line instead of killing the page
     *  (WidgetTemplateRenderer, sandbox step G). Same context rules as that include: the caller's context plus
     *  `vars` on top. `mff_` prefix = allowed inside the sandbox, so a slot child renders through it too. */
    private static function mffRenderWidget(): TwigFunction {
        return new TwigFunction(
            'mff_render_widget',
            static function (Environment $env, array $context, string $twigCode, array $vars, string $type, string $widgetId): Markup {
                return new Markup(WidgetTemplateRenderer::render($env, $twigCode, $vars + $context, $type, $widgetId), 'UTF-8');
            },
            ['needs_environment' => true, 'needs_context' => true, 'is_safe' => ['html']],
        );
    }
}
