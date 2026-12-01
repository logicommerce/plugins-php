<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig;

use FWK\Core\Resources\Utils;
use FWK\Core\Theme\Theme;
use Twig\Environment;
use Twig\Extension\SandboxExtension;

/**
 * Renders a store plugin's twig for a core hook outside the widget sandbox, in a copy of the environment so the widget
 * can not include it afterwards (Twig 3.5 checks a template once, when it loads it).
 *
 * @see WidgetApi::getPluginTemplate()
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig
 */
final class PluginTemplate {

    private const TEMPLATE = 'plugins/%s/core/macros/modes/%s/%s.html.twig';

    private const MODULE = '/^[a-z0-9]+(\.[a-z0-9]+)+$/D';

    private const HOOK = '/^[a-zA-Z0-9]+(\/[a-zA-Z0-9]+)*$/D';

    /**
     * Returns the plugin's twig for the hook, without the variables that would override a global; empty when it has none.
     *
     * @param Environment $env
     * @param string $module
     * @param string $hook
     * @param array $variables
     *
     * @return string
     */
    public static function render(Environment $env, string $module, string $hook, array $variables = []): string {
        if (preg_match(self::MODULE, $module) !== 1 || preg_match(self::HOOK, $hook) !== 1 || !class_exists(Theme::class)) {
            return '';
        }
        $template = sprintf(self::TEMPLATE, Utils::getCamelFromSnake($module, '.'), Theme::getInstance()->getMode(), $hook);
        if (!$env->getLoader()->exists($template)) {
            return '';
        }
        $sandbox = $env->hasExtension(SandboxExtension::class) ? $env->getExtension(SandboxExtension::class) : null;
        $sandboxed = $sandbox !== null && $sandbox->isSandboxed() && !$sandbox->isSandboxedGlobally();
        if ($sandboxed) {
            $sandbox->disableSandbox();
        }
        try {
            return (clone $env)->render($template, array_diff_key($variables, $env->getGlobals()));
        } finally {
            if ($sandboxed) {
                $sandbox->enableSandbox();
            }
        }
    }
}
