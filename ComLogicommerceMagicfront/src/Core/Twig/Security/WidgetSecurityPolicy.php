<?php

namespace Plugins\ComLogicommerceMagicfront\Core\Twig\Security;

use Twig\Markup;
use Twig\Sandbox\SecurityNotAllowedFilterError;
use Twig\Sandbox\SecurityNotAllowedFunctionError;
use Twig\Sandbox\SecurityNotAllowedMethodError;
use Twig\Sandbox\SecurityNotAllowedPropertyError;
use Twig\Sandbox\SecurityNotAllowedTagError;
use Twig\Sandbox\SecurityPolicyInterface;

/**
 * What a widget template may use when it renders inside the Twig sandbox.
 *
 * A widget template is Twig written by whoever authored the widget, and it runs in the store (this plugin) and in the
 * preview renderer (docker). Without a sandbox, Twig lets a template reach PHP: `filter`, `map`, `sort` and `reduce`
 * accept a callable given as a string, so `['id']|map('system')` runs a shell command. The sandbox closes that — in
 * sandbox mode those four filters only take an arrow function — and this policy is the whitelist of everything
 * else.
 *
 * Where it applies: the preview renderer sandboxes everything it renders (it renders nothing but widgets); the store
 * sandboxes each widget's own template — `include(…, sandboxed = true)` in the core widgets macro, and
 * {@see \Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\WidgetTwigRenderingTrait} for a single widget —
 * so the theme's templates around it never pay for it.
 *
 * The lists come from the real catalog (every `widgets/<family>/v<N>.json`) plus the plugin's own core templates
 * (`twigCoreTemplates/`), which render inside the same sandbox because a widget calls them. Anything outside them is
 * refused with a SecurityError naming the tag, filter, function or method.
 *
 * - Functions: the plugin's own `mff_*` family (declared in PluginTwigBootstrap; any new one is allowed without
 *   touching this list) plus the few Twig core functions the catalog uses.
 * - Objects (v2, 29-09-2026): a template only reaches the objects the store hands it — the SDK's DTOs (`SDK\…`), the
 *   framework's theme/session carriers (`FWK\…`), this plugin's own DTOs, Twig's `Markup` and dates. Anything else that
 *   could leak into a context (a `ReflectionClass`, a `Closure`, a `PDO`, a `SplFileObject`) is refused by class,
 *   whatever its method is called ({@see ALLOWED_OBJECT_NAMESPACES}, {@see ALLOWED_OBJECT_CLASSES}). Being printable
 *   is not a pass: until 09-10-2026 any `\Stringable` was allowed, and a `SplFileObject` is one — printing it, or its
 *   `getCurrentLine()`, reads the file it opened on the server (#4286).
 * - Being LogiCommerce's is not a pass either (v3, 10-10-2026, #4356). Those namespaces also hold what ACTS instead of
 *   carrying data: the API services and their connection (which holds the API token), the environment, the loader, the
 *   router, the controllers. None of them is handed to a template today, but nothing would stop one that got there:
 *   they are refused by namespace or by class ({@see DENIED_OBJECT_NAMESPACES}, {@see DENIED_OBJECT_CLASSES}). The
 *   framework keeps two data classes among its services, the product page's packs, and those are let in by their exact
 *   name ({@see ALLOWED_DATA_CLASSES_IN_DENIED_NAMESPACES}, v4, 14-10-2026, #6615). Another plugin's DTO is that data too
 *   (v6, 19-11-2026): the FWK hands the payment systems of a payment plugin as the plugin's own subclass of the SDK's,
 *   and their properties as the plugin's own class built on the SDK's {@see DATA_TRAIT}. It is let in when it extends a
 *   class of an allowed namespace or uses that trait, and none of its parents is in a denied one, so a plugin's service
 *   built on the SDK's stays out.
 * - Methods: only accessors (`get*`, `is*`, `has*`) and `__toString` — how `product.name` reaches a SDK object. And
 *   being called like an accessor is not a pass (v3): an accessor that NEEDS arguments is refused, because that is
 *   where a getter stops reading what it carries and starts looking things up (`viewHelpers` hands helpers whose
 *   `get…(args)` call the API). The one object a template calls with arguments is this plugin's own API
 *   (`mff_api.label('KEY')`, {@see CALLABLE_WITH_ARGUMENTS}). A few accessors of the global `session` are refused by
 *   name too, because they write the session, call the API or hand over its raw state ({@see DENIED_METHODS}). And
 *   never a secret, whatever the class: an accessor whose name says password, secret, api key, private key,
 *   credential or salt is refused ({@see DENIED_MEMBER_PATTERN}). Tokens and hashes stay reachable: the catalogue reads
 *   a saved card's token (paymentCards) and a basket row's hash (basketContent) for the buyer's own actions. A member
 *   the pattern catches by its name but that carries no secret is let in by its exact name (v5, 19-10-2026, #8260):
 *   the account page's «set a new password» link ({@see ALLOWED_MEMBERS_THE_PATTERN_CATCHES}).
 * - Properties: the same class allowlist and the same secret patterns. Arrays are never checked (the `shared` mirror
 *   is arrays, pruned by {@see SharedDataProvider} with the same patterns), and a public property is data, not behaviour.
 *
 * `include()` is allowed because the core widgets macro renders each widget through it (`sandboxed = true`); what it
 * includes renders sandboxed too. Deliberately NOT allowed: `constant()` (it reads any PHP constant, and a store
 * defines secrets as constants), `source()`, `dump()`, and every tag outside the list (`sandbox`, `embed`,
 * `extends`, `use`, `block`…).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig\Security
 */
final class WidgetSecurityPolicy implements SecurityPolicyInterface {

    public const ALLOWED_TAGS = ['if', 'for', 'set', 'import', 'from', 'macro', 'include', 'apply'];

    public const ALLOWED_FILTERS = [
        'abs', 'batch', 'capitalize', 'column', 'date', 'default', 'e', 'escape', 'filter', 'first', 'format',
        'join', 'json_encode', 'keys', 'last', 'length', 'lower', 'map', 'merge', 'nl2br', 'number_format', 'raw',
        'reduce', 'replace', 'reverse', 'round', 'slice', 'sort', 'split', 'striptags', 'title', 'trim', 'upper',
        'url_encode',
    ];

    public const ALLOWED_FUNCTIONS = [
        'attribute', 'cycle', 'date', 'include', 'max', 'min', 'random', 'range', 'template_from_string',
        'addTimerDebugFlag',
    ];

    public const FUNCTION_PREFIX = 'mff_';

    /** Namespaces (prefixes) whose objects a template may read: the data the store hands it. */
    public const ALLOWED_OBJECT_NAMESPACES = ['SDK\\', 'FWK\\', 'Plugins\\ComLogicommerceMagicfront\\'];

    /**
     * Exact classes (or interfaces) outside those namespaces a template may read. Never `\Stringable`: half of PHP's own
     * classes are printable (`SplFileObject`, `SplFileInfo`, `Exception`…), so it would let in any of them.
     */
    public const ALLOWED_OBJECT_CLASSES = [Markup::class, \DateTimeInterface::class];

    /** The trait every DTO of the SDK is built on, and so are other plugins' own DTOs. String, not `::class`. */
    public const DATA_TRAIT = 'SDK\\Core\\Dtos\\Traits\\ElementTrait';

    /**
     * Data classes that live inside a denied namespace, let in by their exact class name: the FWK keeps the product
     * page's packs among its services. `page.productBundles` is a BundleDefinitionsWithGroupings
     * (ProductController::routeProductBundles) and productBundles@1 reads its items and their groupings: refusing
     * `FWK\Services\` whole left the product page without its packs (#6615). Their constructor calls the API, but a
     * template never builds an object; what it reads are plain accessors. Strings, not `::class`.
     */
    public const ALLOWED_DATA_CLASSES_IN_DENIED_NAMESPACES = [
        'FWK\\Services\\Dtos\\BundleDefinitionsWithGroupings', 'FWK\\Services\\Dtos\\BundleDefinitionWithGroupings',
    ];

    /**
     * Namespaces inside the allowed ones whose objects ACT instead of carrying data: the API services (this plugin's too),
     * the controllers. Strings, not `::class`: checking a class must never load it.
     */
    public const DENIED_OBJECT_NAMESPACES = [
        'SDK\\Services\\', 'SDK\\Core\\Services\\', 'FWK\\Services\\', 'FWK\\Controllers\\', 'FWK\\Core\\Controllers\\',
        'Plugins\\ComLogicommerceMagicfront\\Core\\Controllers\\', 'Plugins\\ComLogicommerceMagicfront\\Services\\',
    ];

    /**
     * Classes (or interfaces) inside the allowed namespaces that are machinery, not data: the API connection (it holds the
     * API token), the environment and the application (configuration), the HTTP plumbing, the caches, the loader and the
     * router.
     */
    public const DENIED_OBJECT_CLASSES = [
        'SDK\\Core\\Application', 'SDK\\Core\\Resources\\ApiRequest', 'SDK\\Core\\Resources\\BatchRequests',
        'SDK\\Core\\Resources\\Connection', 'SDK\\Core\\Resources\\Cookie', 'SDK\\Core\\Resources\\Environment',
        'SDK\\Core\\Resources\\Header', 'SDK\\Core\\Resources\\HttpRequest', 'SDK\\Core\\Resources\\Interceptor',
        'SDK\\Core\\Resources\\PluginTriggers', 'SDK\\Core\\Resources\\Redis', 'SDK\\Core\\Resources\\RedisCache',
        'SDK\\Core\\Resources\\RedisSessionHandler', 'SDK\\Core\\Resources\\RequestHandler', 'SDK\\Core\\Resources\\Server',
        'SDK\\Core\\Resources\\VarnishManagement',
        'FWK\\Core\\Resources\\CacheControl', 'FWK\\Core\\Resources\\HealthCheck', 'FWK\\Core\\Resources\\HttpRequest',
        'FWK\\Core\\Resources\\LcFWK', 'FWK\\Core\\Resources\\Loader', 'FWK\\Core\\Resources\\Registry',
        'FWK\\Core\\Resources\\Response', 'FWK\\Core\\Resources\\Router', 'FWK\\Core\\Resources\\RouterFactory',
    ];

    /**
     * Accessors refused by name (lower case) on a class, though they read like a getter: `isInitLastVersion` writes the
     * session, `getDefaultOneId` calls the API, `getValue`/`getValues` hand over the raw session map where every plugin
     * keeps its own state, and `getBasketToken` is the key of the buyer's basket.
     */
    public const DENIED_METHODS = [
        'FWK\\Core\\Resources\\Session' => ['isinitlastversion', 'getvalue', 'getvalues', 'getbaskettoken'],
        'FWK\\Core\\Resources\\Session\\SessionShoppingList' => ['getdefaultoneid'],
    ];

    /** The only objects whose accessors a template may call WITH arguments: this plugin's API (`mff_api`). */
    public const CALLABLE_WITH_ARGUMENTS = ['Plugins\\ComLogicommerceMagicfront\\Core\\Twig\\WidgetApi'];

    /** A member whose name carries a secret is never readable, whatever the class. Tokens and hashes are not here on purpose. */
    public const DENIED_MEMBER_PATTERN = '/password|secret|apikey|api_key|privatekey|private_key|credential|salt|phpcommercetoken/i';

    /**
     * Members {@see DENIED_MEMBER_PATTERN} catches by their name but that carry no secret, let in by their exact name
     * (lower case). `page.passwordReset` is the account page's «set a new password» link, `{hash, valid}`: the hash is
     * the one the buyer brought in the e-mail's URL, and passwordReset@1 sends it back with the new password. Refused,
     * that section came empty for every link and nobody could set a new password (v5, 19-10-2026, #8260).
     */
    public const ALLOWED_MEMBERS_THE_PATTERN_CATCHES = ['getpasswordreset', 'passwordreset'];

    public function checkSecurity($tags, $filters, $functions): void {
        foreach ($tags as $tag) {
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                throw new SecurityNotAllowedTagError(sprintf('Tag "%s" is not allowed in a widget template.', $tag), $tag);
            }
        }
        foreach ($filters as $filter) {
            if (!in_array($filter, self::ALLOWED_FILTERS, true)) {
                throw new SecurityNotAllowedFilterError(sprintf('Filter "%s" is not allowed in a widget template.', $filter), $filter);
            }
        }
        foreach ($functions as $function) {
            if (!str_starts_with($function, self::FUNCTION_PREFIX) && !in_array($function, self::ALLOWED_FUNCTIONS, true)) {
                throw new SecurityNotAllowedFunctionError(sprintf('Function "%s" is not allowed in a widget template.', $function), $function);
            }
        }
    }

    public function checkMethodAllowed($obj, $method): void {
        if ($obj instanceof Markup) {
            return;
        }
        $name = strtolower((string) $method);
        if (!self::isAllowedObject($obj)) {
            throw new SecurityNotAllowedMethodError(
                sprintf('Objects of class "%s" are not readable from a widget template.', get_class($obj)),
                get_class($obj),
                $method
            );
        }
        if (preg_match(self::DENIED_MEMBER_PATTERN, $name) === 1 && !in_array($name, self::ALLOWED_MEMBERS_THE_PATTERN_CATCHES, true)) {
            throw new SecurityNotAllowedMethodError(
                sprintf('Method "%s" of "%s" reads a secret: not allowed in a widget template.', $method, get_class($obj)),
                get_class($obj),
                $method
            );
        }
        foreach (self::DENIED_METHODS as $class => $methods) {
            if ($obj instanceof $class && in_array($name, $methods, true)) {
                throw new SecurityNotAllowedMethodError(
                    sprintf('Method "%s" of "%s" does more than read: not allowed in a widget template.', $method, get_class($obj)),
                    get_class($obj),
                    $method
                );
            }
        }
        if ($name === '__tostring') {
            return;
        }
        if (preg_match('/^(get|is|has)[a-z0-9_]/', $name) === 1) {
            if (self::needsArguments($obj, (string) $method) && !self::isCallableWithArguments($obj)) {
                throw new SecurityNotAllowedMethodError(
                    sprintf('Method "%s" of "%s" needs arguments: not allowed in a widget template.', $method, get_class($obj)),
                    get_class($obj),
                    $method
                );
            }
            return;
        }
        throw new SecurityNotAllowedMethodError(
            sprintf('Calling "%s" method on a "%s" object is not allowed in a widget template.', $method, get_class($obj)),
            get_class($obj),
            $method
        );
    }

    public function checkPropertyAllowed($obj, $property): void {
        if (!self::isAllowedObject($obj)) {
            throw new SecurityNotAllowedPropertyError(
                sprintf('Objects of class "%s" are not readable from a widget template.', get_class($obj)),
                get_class($obj),
                $property
            );
        }
        if (preg_match(self::DENIED_MEMBER_PATTERN, (string) $property) === 1
            && !in_array(strtolower((string) $property), self::ALLOWED_MEMBERS_THE_PATTERN_CATCHES, true)) {
            throw new SecurityNotAllowedPropertyError(
                sprintf('Property "%s" of "%s" reads a secret: not allowed in a widget template.', $property, get_class($obj)),
                get_class($obj),
                $property
            );
        }
    }

    /**
     * The object belongs to the store's data (SDK, framework, this plugin) or is one of the few plain carriers, and is
     * not one of the machinery classes those namespaces also hold.
     */
    public static function isAllowedObject(object $obj): bool {
        foreach (self::ALLOWED_OBJECT_CLASSES as $class) {
            if ($obj instanceof $class) {
                return true;
            }
        }
        $fqcn = get_class($obj);
        if (in_array($fqcn, self::ALLOWED_DATA_CLASSES_IN_DENIED_NAMESPACES, true)) {
            return true;
        }
        foreach (self::DENIED_OBJECT_NAMESPACES as $prefix) {
            if (str_starts_with($fqcn, $prefix)) {
                return false;
            }
        }
        foreach (self::DENIED_OBJECT_CLASSES as $class) {
            if ($obj instanceof $class) {
                return false;
            }
        }
        foreach (self::ALLOWED_OBJECT_NAMESPACES as $prefix) {
            if (str_starts_with($fqcn, $prefix)) {
                return true;
            }
        }
        return self::extendsAllowedData($obj);
    }

    /** A class outside the allowed namespaces built on their data (a parent inside them or the SDK's DTO trait) and with no parent in a denied one: another plugin's DTO. */
    private static function extendsAllowedData(object $obj): bool {
        $allowed = isset(class_uses($obj)[self::DATA_TRAIT]);
        foreach (class_parents($obj) as $parent) {
            foreach (self::DENIED_OBJECT_NAMESPACES as $prefix) {
                if (str_starts_with($parent, $prefix)) {
                    return false;
                }
            }
            foreach (self::ALLOWED_OBJECT_NAMESPACES as $prefix) {
                $allowed = $allowed || str_starts_with($parent, $prefix);
            }
            $allowed = $allowed || isset(class_uses($parent)[self::DATA_TRAIT]);
        }
        return $allowed;
    }

    /** The method has a parameter without default value; one only `__call` knows is treated the same (nothing says what it does). */
    private static function needsArguments(object $obj, string $method): bool {
        try {
            return (new \ReflectionMethod($obj, $method))->getNumberOfRequiredParameters() > 0;
        } catch (\ReflectionException) {
            return true;
        }
    }

    private static function isCallableWithArguments(object $obj): bool {
        foreach (self::CALLABLE_WITH_ARGUMENTS as $class) {
            if ($obj instanceof $class) {
                return true;
            }
        }
        return false;
    }
}
