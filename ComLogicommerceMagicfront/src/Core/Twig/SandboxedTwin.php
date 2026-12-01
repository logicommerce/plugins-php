<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig;

use Plugins\ComLogicommerceMagicfront\Core\Twig\Functions\MagicfrontTwigFunctions;
use Plugins\ComLogicommerceMagicfront\Core\Twig\Security\WidgetSecurityPolicy;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\CoreExtension;
use Twig\Extension\EscaperExtension;
use Twig\Extension\SandboxExtension;
use Twig\RuntimeLoader\RuntimeLoaderInterface;

/**
 * The environment a widget's own template renders in when the caller's has no widget sandbox.
 *
 * The store renders the widgets macro in FWK's CORE environment (TwigLoader::loadCore), and FWK loads its core macros
 * there BEFORE the plugin's initializer runs: by then the environment is initialised and Twig refuses any new
 * extension. So the sandbox cannot be added to it, and until 30-09-2026 the macro's `include(…, sandboxed = true)`
 * rendered every widget of a full page UNsandboxed and said nothing.
 *
 * The twin is a fresh environment built once per request from that one: same loader (twigCoreTemplates), same options
 * (charset, cache, debug, strict variables, autoescape, date and number formats), every extension, loose function,
 * filter and test the original has, its globals, its runtimes (delegated), the plugin's late-bound `mff_*` functions,
 * and the widget sandbox (WidgetSecurityPolicy, off until a widget turns it on). Anything that fails while building it
 * leaves no twin: the caller then paints the empty marker, never the widget unsandboxed.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig
 */
final class SandboxedTwin {

    /** @var \WeakMap<Environment, Environment|false>|null one twin (or one failure) per original environment */
    private static ?\WeakMap $twins = null;

    /** The late-bound `mff_*` functions' context, set by {@see PluginTwigBootstrap::applyLazyFunctions()}. */
    private static ?ContextBuilder $context = null;

    public static function useContext(ContextBuilder $context): void {
        self::$context = $context;
    }

    /**
     * An environment with the widget sandbox for rendering in place of $env: $env itself when it already has one,
     * its twin otherwise, null when no twin could be built.
     */
    public static function of(Environment $env): ?Environment {
        if ($env->hasExtension(SandboxExtension::class)) {
            return $env;
        }
        self::$twins ??= new \WeakMap();
        if (!isset(self::$twins[$env])) {
            try {
                self::$twins[$env] = self::build($env);
            } catch (\Throwable $e) {
                error_log('[MagicFront] ' . json_encode([
                    'eventType'  => 'widget_sandbox_twin_failed',
                    'level'      => 'ERROR',
                    'errorClass' => $e::class,
                    'message'    => $e->getMessage(),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                self::$twins[$env] = false;
            }
        }
        return self::$twins[$env] ?: null;
    }

    private static function build(Environment $original): Environment {
        $escaper = $original->getExtension(EscaperExtension::class);
        $twin = new Environment($original->getLoader(), [
            'debug'            => $original->isDebug(),
            'charset'          => $original->getCharset(),
            'cache'            => $original->getCache(false),
            'auto_reload'      => $original->isAutoReload(),
            'strict_variables' => $original->isStrictVariables(),
            'autoescape'       => $escaper->getDefaultStrategy('widget.html'),
        ]);

        // Globals first: Twig takes none once the twin is initialised.
        foreach ($original->getGlobals() as $name => $value) {
            $twin->addGlobal($name, $value);
        }

        // Every extension of the original (FWK's CORE ones, StringLoader, Debug…), the same instances.
        $fromExtensions = ['functions' => [], 'filters' => [], 'tests' => []];
        foreach ($original->getExtensions() as $class => $extension) {
            foreach ($extension->getFunctions() as $f) {
                $fromExtensions['functions'][$f->getName()] = $f;
            }
            foreach ($extension->getFilters() as $f) {
                $fromExtensions['filters'][$f->getName()] = $f;
            }
            foreach ($extension->getTests() as $t) {
                $fromExtensions['tests'][$t->getName()] = $t;
            }
            if (!$twin->hasExtension($class)) {
                $twin->addExtension($extension);
            }
        }
        // …and what was registered loose on it (addFunction/addFilter/addTest, outside any extension), INCLUDING a
        // loose one that replaces an extension's under the same name: FWK swaps Twig's `date` filter for the store's
        // own (TwigFunctionsHtml::localizedDateFilter, the store's time zone, no environment argument). Skipped, the
        // twin painted dates with Twig's filter, and as both environments share the compiled-template cache, a template
        // compiled in one and run in the other called `date` with the other's signature: a TypeError, and the widget
        // (postMeta) came out as the empty «not shown» marker (03-11-2026).
        foreach ($original->getFunctions() as $name => $function) {
            if (($fromExtensions['functions'][$name] ?? null) !== $function) {
                $twin->addFunction($function);
            }
        }
        foreach ($original->getFilters() as $name => $filter) {
            if (($fromExtensions['filters'][$name] ?? null) !== $filter) {
                $twin->addFilter($filter);
            }
        }
        foreach ($original->getTests() as $name => $test) {
            if (($fromExtensions['tests'][$name] ?? null) !== $test) {
                $twin->addTest($test);
            }
        }

        // Runtimes the original's extensions ask for: the original's own loaders answer them.
        $twin->addRuntimeLoader(new class($original) implements RuntimeLoaderInterface {
            public function __construct(private Environment $original) {
            }

            public function load(string $class) {
                try {
                    return $this->original->getRuntime($class);
                } catch (RuntimeError) {
                    return null;
                }
            }
        });

        if (self::$context !== null) {
            MagicfrontTwigFunctions::registerLateBinding($twin, self::$context);
        }
        $twin->addExtension(new SandboxExtension(new WidgetSecurityPolicy(), false));

        $from = $original->getExtension(CoreExtension::class);
        $to = $twin->getExtension(CoreExtension::class);
        $to->setTimezone($from->getTimezone());
        $to->setDateFormat(...$from->getDateFormat());
        $to->setNumberFormat(...$from->getNumberFormat());

        return $twin;
    }
}
