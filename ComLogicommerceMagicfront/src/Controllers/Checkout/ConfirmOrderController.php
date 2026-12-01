<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Checkout;

use FWK\Controllers\Checkout\ConfirmOrderController as FWKConfirmOrderController;
use FWK\Core\Controllers\Controller;
use FWK\ViewHelpers\Document\Macro\ConfirmOrder;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\OrderBasket;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\MagicfrontTrait;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PageRelationResolver;
use Plugins\ComLogicommerceMagicfront\Enums\ServiceData;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSettingValue;
use Plugins\ComLogicommerceMagicfront\Services\OrderService;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Common\Route;

/**
 * Plugin override for the confirm order route (RouteType::CHECKOUT_CONFIRM_ORDER): the «Order confirmed» page of the
 * checkout page, with the confirmOrder macro arguments and the order for the checkout's basket widgets.
 *
 * @see FWKConfirmOrderController
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Checkout
 */
class ConfirmOrderController extends FWKConfirmOrderController {
    use MagicfrontTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->magicfrontInit($route);
    }

    protected function setBatchData(BatchRequests $request): void {
        parent::setBatchData($request);
        $this->setMagicfrontBatchData($request);
    }

    protected function setData(array $additionalData = []): void {
        parent::setData($additionalData);
        $this->setMagicfrontData();
        $this->attachConfirmOrder();
    }

    /**
     * Attaches to the widgets the confirm order page, the confirmOrder macro arguments and the order in the basket's shape.
     */
    private function attachConfirmOrder(): void {
        $order = $this->getControllerData(Controller::CONTROLLER_ITEM);
        $confirmOrder = new ConfirmOrder([
            'order' => $order,
            'confirmOrderPlugins' => $this->getControllerData('confirmOrderPlugins'),
        ]);
        $arguments = $confirmOrder->getViewParameters();
        $view = OrderBasket::getView(OrderService::getInstance()->getOrderDocument($order));
        PageRelationResolver::attachWidgetData($this->pages, [
            'setCheckoutScreen' => WidgetSettingValue::SCREEN_KEY_CONFIRM_ORDER,
            'setConfirmOrder' => $arguments,
            'setOrderBasket' => $view['basket'],
            'addService' => [ServiceData::CHECKOUT_BASKET => $view],
            'addLoadedData' => ServiceData::CHECKOUT_BASKET,
        ]);
    }
}
