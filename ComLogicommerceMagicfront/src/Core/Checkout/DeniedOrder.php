<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Checkout;

/**
 * This is the 'DeniedOrder' class.
 * It holds the cases of the denied order page, by the code LogiCommerce sends it with, as its deniedOrderMessage macro.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Checkout
 */
final class DeniedOrder {

    public const ADDRESS_COUNTRY = 'addressCountry';

    public const BASKET = 'basket';

    public const INVALID_DATA = 'invalidData';

    public const PAYMENT = 'payment';

    private const CASES = [
        'A01000-ENDORDER' => self::BASKET,
        'A01000-INVALID_REQUEST_BODY' => self::INVALID_DATA,
        'ALLOW_DIFFERENT_COUNTRIES_ON_BILLING_AND_SHIPPING_ADDRESS_COUNTRY_ERROR' => self::ADDRESS_COUNTRY,
    ];

    /**
     * Returns the case of the given code; a code without its own is a payment that did not go through.
     *
     * @param string $code
     *
     * @return string
     */
    public static function getCase(string $code): string {
        return self::CASES[$code] ?? self::PAYMENT;
    }

    /**
     * Returns the data of the denied order page: the code, its case, the basket errors and the failed fields.
     *
     * @param string $code
     * @param string[] $basketErrors
     * @param string $fields
     *
     * @return array
     */
    public static function getData(string $code, array $basketErrors, string $fields): array {
        $case = self::getCase($code);
        return [
            'code' => $code,
            'case' => $case,
            'warnings' => $case === self::BASKET ? $basketErrors : [],
            'fields' => $case === self::INVALID_DATA ? $fields : '',
        ];
    }
}
