<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Checkout;

use SDK\Enums\DocumentRowType;

/**
 * This is the 'OrderBasket' class.
 * It gives the order of the confirm order page in the shape of the basket the checkout widgets read (checkoutBasket,
 * checkoutBasketSummary, checkoutTaxDisclosure), from the view parameters LogiCommerce's Document macro computes.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Checkout
 */
final class OrderBasket {

    private const ROW_CLASS_NAMES = [
        DocumentRowType::PRODUCT => 'basket basketProduct',
        DocumentRowType::BUNDLE => 'basket basketBundleProduct',
        DocumentRowType::LINKED => 'basket basketLinked',
        DocumentRowType::GIFT => 'basket basketGift',
    ];

    private const ROW_CLASS_NAME = 'basket';

    private const DISCOUNT_TYPE = 'AMOUNT';

    private const WITH_TAXES = 'WithTaxes';

    /**
     * Returns the checkoutBasket view of the order of the given Document macro view parameters, read only.
     *
     * @param array $document
     *
     * @return array
     */
    public static function getView(array $document): array {
        return [
            'empty' => false,
            'editable' => false,
            'saveForLater' => false,
            'showWarnings' => false,
            'showLockedStocks' => false,
            'totalProductDiscounts' => $document['totalProductDiscounts'],
            'basket' => self::getBasket($document['document']),
        ];
    }

    /**
     * Returns the given order in the basket's shape: its rows, taxes, totals, delivery, payment system and discounts.
     *
     * @param array $order
     *
     * @return array
     */
    public static function getBasket(array $order): array {
        return [
            'items' => array_map([self::class, 'getRow'], $order['items']),
            'taxes' => array_map([self::class, 'getTax'], $order['taxes']),
            'totals' => $order['totals'],
            'delivery' => is_null($order['delivery']) ? null : self::getDelivery($order['delivery']),
            'paymentSystem' => is_null($order['paymentSystem']) ? null : ['language' => ['name' => $order['paymentSystem']['name']]],
            'appliedDiscounts' => array_map([self::class, 'getDiscount'], $order['discounts']),
        ];
    }

    /**
     * Returns the given order row in the basket row's shape.
     *
     * @param array $row
     *
     * @return array
     */
    private static function getRow(array $row): array {
        $prices = $row['richPrices'];
        return [
            'id' => $row['id'],
            'name' => $row['name'],
            'hash' => $row['hash'],
            'type' => $row['type'] ?? '',
            'quantity' => $row['quantity'],
            'quantityOutput' => (string) $row['quantity'],
            'offer' => $row['offer'] ?? false,
            'className' => self::ROW_CLASS_NAMES[$row['type'] ?? ''] ?? self::ROW_CLASS_NAME,
            'urlSeo' => $row['link'] ?? '',
            'images' => ['smallImage' => $row['image']],
            'codes' => $row['codes'],
            'combination' => $row['combination'] ?? null,
            'brandName' => $row['brandName'] ?? '',
            'options' => array_map([self::class, 'getOption'], $row['options'] ?? []),
            'appliedDiscounts' => array_map([self::class, 'getDiscount'], $row['discounts'] ?? []),
            'prices' => self::getPrices($prices, $row['quantity'], ''),
            'pricesWithTaxes' => self::getPrices($prices, $row['quantity'], self::WITH_TAXES),
            'subtotal' => $prices['totalWithDiscounts'] ?? $prices['total'],
            'total' => $prices['totalWithDiscountsWithTaxes'] ?? $prices['totalWithTaxes'],
            'totalDiscounts' => $prices['totalDiscountsValue'] ?? 0,
            'items' => array_map([self::class, 'getRow'], $row['items'] ?? []),
            'customTagValues' => [],
            'warningSeverity' => '',
            'lockedStockTimer' => null,
        ];
    }

    /**
     * Returns the unit and row prices of the given rich prices, with or without taxes as the suffix says.
     *
     * @param array $prices
     * @param int $quantity
     * @param string $suffix
     *
     * @return array
     */
    private static function getPrices(array $prices, int $quantity, string $suffix): array {
        return [
            'unitPrice' => $prices['price' . $suffix],
            'unitPreviousPrice' => $prices['previousPrice' . $suffix],
            'price' => $prices['total' . $suffix],
            'previousPrice' => $prices['previousPrice' . $suffix] * $quantity,
        ];
    }

    /**
     * Returns the given order row option in the basket option's shape.
     *
     * @param array $option
     *
     * @return array
     */
    private static function getOption(array $option): array {
        $values = array_column($option['values'], 'value');
        return [
            'name' => $option['name'],
            'type' => $option['valueType'],
            'value' => ['value' => $values[0] ?? '', 'shortDescription' => '', 'sku' => $option['sku']],
            'values' => $values,
            'valueList' => array_map(static fn(string $value): array => ['value' => $value, 'shortDescription' => ''], $values),
        ];
    }

    /**
     * Returns the given order discount in the basket discount's shape.
     *
     * @param array $discount
     *
     * @return array
     */
    private static function getDiscount(array $discount): array {
        return [
            'type' => self::DISCOUNT_TYPE,
            'amountType' => '',
            'name' => $discount['name'],
            'value' => $discount['value'],
            'valueWithTaxes' => $discount['valueWithTaxes'],
            'discountValue' => $discount['value'],
        ];
    }

    /**
     * Returns the given order tax in the basket tax's shape: the base before the discount and the discount apart.
     *
     * @param array $tax
     *
     * @return array
     */
    private static function getTax(array $tax): array {
        return [
            'base' => $tax['baseWithoutDiscounts'],
            'discount' => $tax['discount'],
            'taxRate' => $tax['taxRate'],
            'reRate' => $tax['reRate'] ?? 0,
        ];
    }

    /**
     * Returns the given order delivery in the basket delivery's shape: each shipment's shipping with its prices and names.
     *
     * @param array $delivery
     *
     * @return array
     */
    private static function getDelivery(array $delivery): array {
        $shipments = [];
        foreach ($delivery['shipments'] ?? [] as $shipment) {
            $shipping = $shipment['shipping'];
            $shipments[] = ['shipping' => is_null($shipping) ? null : [
                'prices' => ['price' => $shipping['price']],
                'pricesWithTaxes' => ['price' => $shipping['priceWithTaxes']],
                'type' => ['shipper' => ['language' => ['name' => $shipping['name']]], 'language' => ['name' => $shipping['shippingTypeName']]],
                'appliedDiscounts' => array_map([self::class, 'getDiscount'], $shipping['discounts']),
            ]];
        }
        return ['type' => $delivery['type'], 'shipments' => $shipments];
    }
}
