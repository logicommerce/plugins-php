<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig;

use Twig\Environment;
use Twig\Error\Error as TwigError;
use Twig\Error\SyntaxError;
use Twig\Extension\SandboxExtension;
use Twig\Sandbox\SecurityError;

/**
 * Renders ONE widget's own template inside the sandbox (WidgetSecurityPolicy) and makes a failure visible instead of
 * mute. Until 29-09-2026 a refused or broken widget template threw through the whole page: the shopper got the
 * store's error page and nothing said which widget. Now the widget paints an empty marker where it was
 * (`<!-- mff:widget-refused … -->`, the rest of the page intact) and ONE structured line goes to the PHP error log
 * (`widget_template_render_refused`: type, id, reason, line, message), so the failure is diagnosable from the logs
 * and the canvas can point at the widget. Sandbox step G (#134).
 *
 * The two render paths of the plugin go through here so they cannot drift: the widgets macro
 * (`mff_render_widget`, whole page and slot children) and the per-widget refresh (`WidgetTwigRenderingTrait`).
 * Created INSIDE the sandbox on purpose: Twig checks a template's tags, filters and functions when it loads it.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig
 */
final class WidgetTemplateRenderer {

    public const EVENT_RENDER_REFUSED = 'widget_template_render_refused';

    /** What the store paints where the widget was. An HTML comment: invisible to the shopper, greppable in the DOM. */
    public const MARKER = 'mff:widget-refused';

    /**
     * @param array<string, mixed> $context the widget's template context (page, moduleType, widgetId, …)
     */
    public static function render(Environment $env, string $twigCode, array $context, string $type, string $widgetId): string {
        // The store's widgets macro runs in FWK's core environment, which cannot take the sandbox: render in its twin.
        $env = SandboxedTwin::of($env);
        if ($env === null) {
            // Closed on failure: a widget template never renders outside the sandbox, and the page never dies for it.
            self::log($type, $widgetId, 'no_sandbox', new \LogicException('No sandboxed Twig environment for widget templates.'));
            return self::marker($type, $widgetId, 'no_sandbox');
        }
        /** @var SandboxExtension $sandbox */
        $sandbox = $env->getExtension(SandboxExtension::class);
        $wasSandboxed = $sandbox->isSandboxed();
        $sandbox->enableSandbox();
        try {
            return $env->createTemplate($twigCode)->render($context + [WidgetApi::VARIABLE => WidgetApi::forEnvironment($env)]);
        } catch (SecurityError $e) {
            $reason = 'sandbox';
            $error = $e;
        } catch (SyntaxError $e) {
            $reason = 'syntax';
            $error = $e;
        } catch (TwigError $e) {
            $reason = 'twig';
            $error = $e;
        } catch (\Throwable $e) {
            $reason = 'runtime';
            $error = $e;
        } finally {
            if (!$wasSandboxed) {
                $sandbox->disableSandbox();
            }
        }
        self::log($type, $widgetId, $reason, $error);
        return self::marker($type, $widgetId, $reason);
    }

    public static function marker(string $type, string $widgetId, string $reason): string {
        return '<!-- ' . self::MARKER
            . ' type="' . self::token($type) . '"'
            . ' id="' . self::token($widgetId) . '"'
            . ' reason="' . self::token($reason) . '" -->';
    }

    private static function log(string $type, string $widgetId, string $reason, \Throwable $error): void {
        $line = $error instanceof TwigError ? $error->getTemplateLine() : null;
        $message = $error instanceof TwigError ? $error->getRawMessage() : $error->getMessage();
        error_log('[MagicFront] ' . json_encode([
            'eventType'  => self::EVENT_RENDER_REFUSED,
            'level'      => $reason === 'runtime' ? 'ERROR' : 'WARN',
            'widgetType' => $type,
            'widgetId'   => $widgetId,
            'reason'     => $reason,
            'line'       => $line,
            'errorClass' => $error::class,
            'message'    => $message,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Only what an id can carry, so a value can never close the comment or the attribute. */
    private static function token(string $value): string {
        return (string) preg_replace('/[^A-Za-z0-9_.:@-]/', '_', $value);
    }
}
