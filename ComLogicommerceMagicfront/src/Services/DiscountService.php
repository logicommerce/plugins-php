<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\Resources\Session;
use FWK\Services\DiscountService as FWKDiscountService;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Services\Parameters\Groups\DiscountSelectableGiftsParametersGroup;

/**
 * The discount service of the plugin: the basket's selectable gifts.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class DiscountService extends FWKDiscountService {
    use WidgetServiceTrait;

    /**
     * Returns the basket's selectable-gift groups by discount id, as the commerce derives them from its discounts.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array
     */
    public function getWidgetCheckoutSelectableGifts(?PluginPage $widget): array {
        $basket = Session::getInstance()->getBasket();
        if ($basket === null) {
            return [];
        }
        $params = new DiscountSelectableGiftsParametersGroup();
        $this->generateParametersGroupFromWidget($params, $widget);
        return json_decode(json_encode($this->getAllSelectableGiftProductsFromBasket($basket, $params)), true);
    }
}
