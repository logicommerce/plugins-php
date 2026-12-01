<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Dtos\Common;

use SDK\Core\Dtos\Element;
use SDK\Core\Dtos\Traits\ElementTrait;

/**
 * One plugin type of `shared.plugins` (`shared.plugins.captcha`…). Its properties are the keys a widget reads
 * (toArray()). A type that needs more data gets it here, never the plugin's properties: they may hold its keys.
 *
 * @see BaseShared
 *
 * @package Plugins\ComLogicommerceMagicfront\Dtos\Common
 */
class SharedPlugin extends Element {
    use ElementTrait;

    protected bool $enabled = false;

    /** @var string[] the modules of the store's plugins that provide this type (`com.logicommerce.googleconnect`…), in the store's order */
    protected array $modules = [];

    /**
     * Sets whether a plugin of the store provides this type.
     *
     * @param bool $enabled
     */
    public function setEnabled(bool $enabled): void {
        $this->enabled = $enabled;
    }

    /**
     * Returns whether a plugin of the store provides this type.
     *
     * @return bool
     */
    public function isEnabled(): bool {
        return $this->enabled;
    }

    /**
     * Sets the modules of the store's plugins that provide this type (`shared.plugins.oauth.modules`): a widget that
     * paints one button per connector (the account panel's social sign-in) shows only those the store has.
     *
     * @param string[] $modules
     */
    public function setModules(array $modules): void {
        $this->modules = array_values($modules);
    }

    /**
     * Returns the modules of the store's plugins that provide this type, in the store's order.
     *
     * @return string[]
     */
    public function getModules(): array {
        return $this->modules;
    }
}
