<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Checkout;

use FWK\Controllers\Checkout\DeniedOrderController as FWKDeniedOrderController;
use FWK\Enums\Parameters;
use FWK\ViewHelpers\Basket\BasketViewHelper;
use FWK\ViewHelpers\Basket\Macro\DeniedOrderMessage;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\DeniedOrder;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\MagicfrontTrait;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PageRelationResolver;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetSettingValue;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Basket\Basket;
use SDK\Dtos\Basket\BasketRows\Product;
use SDK\Dtos\Common\Route;
use SDK\Enums\BasketWarningSeverity;

/**
 * Plugin override for the denied order route (RouteType::CHECKOUT_DENIED_ORDER): the «Order denied» page of the
 * checkout page, with the case of the code, the basket errors and the failed fields, as LogiCommerce's macros build them.
 *
 * @see FWKDeniedOrderController
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Checkout
 */
class DeniedOrderController extends FWKDeniedOrderController {
    use MagicfrontTrait;

    private const WARNING_PREFIX = 'DENIED_ORDER_ERROR_';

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
        $this->attachDeniedOrder();
    }

    /**
     * Attaches to the widgets the denied order page and its data.
     */
    private function attachDeniedOrder(): void {
        $code = (string) $this->getRequestParam(Parameters::CODE, false, '');
        $basket = $this->getSession()?->getBasket();
        $basketErrors = [];
        if ($basket instanceof Basket) {
            $basketErrors = self::getBasketErrors($basket);
        }
        $message = new DeniedOrderMessage(['basket' => $basket, 'errorCode' => $code, 'errorFields' => $this->getControllerData('errorFields')]);
        PageRelationResolver::attachWidgetData($this->pages, [
            'setCheckoutScreen' => WidgetSettingValue::SCREEN_KEY_DENIED_ORDER,
            'setDeniedOrder' => DeniedOrder::getData($code, $basketErrors, $message->getFieldsLabels()),
        ]);
    }

    /**
     * Returns the messages of the error warnings of the given basket and its products.
     *
     * @param Basket $basket
     *
     * @return string[]
     */
    private static function getBasketErrors(Basket $basket): array {
        $warnings = $basket->getBasketWarnings();
        foreach ($basket->getItems() as $item) {
            if ($item instanceof Product) {
                $warnings = array_merge($warnings, $item->getBasketWarnings());
            }
        }
        $errors = [];
        foreach ($warnings as $warning) {
            if ($warning->getSeverity() === BasketWarningSeverity::ERROR) {
                $errors[] = BasketViewHelper::setBasketWarningMessage($warning, $basket, self::WARNING_PREFIX)->getMessage();
            }
        }
        return $errors;
    }
}
