<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use FWK\Core\Resources\Loader;
use FWK\Enums\Services;
use SDK\Core\Dtos\PluginProperties;

/**
 * The store's captcha: the captcha plugin active in the back office (connector type CAPTCHA), the one the store's own
 * forms use to check a token (`FWK\Core\Controllers\Traits\CheckCaptcha`) and without which they never ask for one
 * (`FWK\Core\Form\Form::addCaptcha`). A MagicFront form asks for a captcha when the store has that plugin, and only
 * then: never because of the theme's configuration, which is the store's code and not MagicFront's (user's rule of
 * 14-10). Its script gives the pieces the token (`window.setCaptchaToken`).
 *
 * Looked up once per request: the page that paints the form and the route that receives it ask once each.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class CaptchaPlugin {

    private static ?self $store = null;

    /** @var \Closure(): ?PluginProperties */
    private \Closure $lookup;

    private bool $looked = false;

    private ?PluginProperties $properties = null;

    /** @param \Closure(): ?PluginProperties $lookup */
    public function __construct(\Closure $lookup) {
        $this->lookup = $lookup;
    }

    /** The store's, from the back office through the FWK's plugin service. */
    public static function store(): self {
        return self::$store ??= new self(
            static fn(): ?PluginProperties => Loader::service(Services::PLUGIN)->getCaptchaPluginProperties());
    }

    /**
     * The active captcha plugin, or null when the store has none. A lookup that fails counts as none, as the forms
     * that asked the theme did: a comment is not lost because the API did not answer.
     */
    public function properties(): ?PluginProperties {
        if (!$this->looked) {
            $this->looked = true;
            try {
                $this->properties = ($this->lookup)();
            } catch (\Throwable) {
                $this->properties = null;
            }
        }
        return $this->properties;
    }

    /** Whether a MagicFront form asks for a captcha. */
    public function active(): bool {
        return $this->properties() !== null;
    }
}
