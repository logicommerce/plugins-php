<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\Resources\Language;
use FWK\Services\OrderService as FWKOrderService;
use FWK\ViewHelpers\Document\Macro\Document;
use Plugins\ComLogicommerceMagicfront\Core\Providers\DtoArray;
use Plugins\ComLogicommerceMagicfront\Core\Resources\OrderDetailUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\Element;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Documents\Transactions\Purchases\Order;

/**
 * The order service of the plugin: the order `?mfOrderId=` names, one method for each of its API answers.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class OrderService extends FWKOrderService {
    use WidgetServiceTrait;

    /**
     * Returns the Document macro view parameters of the given order, as the store's confirm order page builds them.
     *
     * @param Order $order
     *
     * @return array
     */
    public function getOrderDocument(Order $order): array {
        $document = new Document(['document' => $order, 'mode' => Document::MODE_DISCLOSURE], Language::getInstance());
        return json_decode(json_encode(DtoArray::normalize($document->getViewParameters())), true) ?? [];
    }

    /**
     * Adds the request of the order, with `?mfOrderId=`.
     *
     * @param BatchRequests $requests
     * @param string $batchName
     */
    public function addGetWidgetOrder(BatchRequests $requests, string $batchName): void {
        $id = self::requestedOrderId();
        if ($id !== null) {
            $this->addGetOrder($requests, $batchName, $id);
        }
    }

    /**
     * Returns the rich order, or NULL without `?mfOrderId=` or when the API does not give it to this user. Not in a
     * batch: the SDK's batch answers `orders/{id}/rich` with an Order, not a RichOrder.
     *
     * @return array|NULL
     */
    public function getWidgetRichOrder(): ?array {
        $id = self::requestedOrderId();
        return $id === null ? null : self::answer($this->getRichOrder($id));
    }

    /**
     * Adds the request of the order's invoices, with `?mfOrderId=`.
     *
     * @param BatchRequests $requests
     * @param string $batchName
     */
    public function addGetWidgetOrderInvoices(BatchRequests $requests, string $batchName): void {
        $id = self::requestedOrderId();
        if ($id !== null) {
            $this->addGetOrderInvoices($requests, $batchName, $id);
        }
    }

    /**
     * Adds the request of the order's returns, with `?mfOrderId=`.
     *
     * @param BatchRequests $requests
     * @param string $batchName
     */
    public function addGetWidgetOrderRmas(BatchRequests $requests, string $batchName): void {
        $id = self::requestedOrderId();
        if ($id !== null) {
            $this->addGetOrderRMAs($requests, $batchName, $id);
        }
    }

    /**
     * Returns the order id `?mfOrderId=` names, or NULL.
     *
     * @return int|NULL
     */
    private static function requestedOrderId(): ?int {
        return OrderDetailUrl::requestedId(RequestQuery::value(OrderDetailUrl::PARAM, RequestQuery::positiveInt()));
    }

    /**
     * Returns the answer as the API gives it, or NULL when the API did not answer.
     *
     * @param mixed $answer
     *
     * @return array|NULL
     */
    private static function answer(mixed $answer): ?array {
        return $answer instanceof Element && $answer->getError() === null ? $answer->toArray() : null;
    }
}
