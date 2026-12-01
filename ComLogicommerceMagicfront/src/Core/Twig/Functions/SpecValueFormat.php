<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Twig\Functions;

/**
 * A technical-sheet value (a product custom tag) as the shopper reads it, behind `mff_api.number` and `mff_api.date`
 * (#2156). The widget decides what to format: `mff_product_specs` hands it each value as it came, and productSpecs
 * asks for these only on a NUMBER or a DATE row.
 *
 * Pure: the store's decimal separator and its date formatter come in from {@see MagicfrontProductFunctions}, so the
 * rules are the same in the store, in the preview renderer and in the plugin tests, which have no FWK.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Twig\Functions
 */
final class SpecValueFormat {

    /**
     * A NUMBER as the merchant typed it, with the store's decimal separator: «41.5» → «41,5» in Spanish. Trailing
     * decimal zeros go («41.0» → «41», «41.50» → «41,5»), as LogiCommerce shows a NUMBER. Nothing else changes: no
     * thousands separator (a year, 2026, would read «2.026»), the leading zeros stay (an EAN, «0012345678905») and the
     * value never goes through a float, so a number of more than 15 digits keeps every one. What is not a plain decimal
     * number («1e3», «41,5», text) comes back as it came.
     */
    public static function number(string $value, string $decimalSeparator): string {
        if (preg_match('/^([+-]?\d+)(?:\.(\d+))?$/', $value, $m) !== 1) {
            return $value;
        }
        $decimals = rtrim($m[2] ?? '', '0');
        return $decimals === '' ? $m[1] : $m[1] . ($decimalSeparator !== '' ? $decimalSeparator : '.') . $decimals;
    }

    /**
     * A DATE in the store's own date format, when it holds an ISO date (`Y-m-d`, with or without a time and its zone).
     * Only the day is formatted, so neither the time nor the zone can move it to another day. `$format(year, month,
     * day)` writes it; an empty answer or an error leaves the value as it came, and so does anything that is not a
     * real ISO date (text, «15/03/2026», «2026-02-30»).
     *
     * @param callable(int, int, int): string $format
     */
    public static function date(string $value, callable $format): string {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/', $value, $m) !== 1
            || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $value;
        }
        try {
            $out = $format((int) $m[1], (int) $m[2], (int) $m[3]);
        } catch (\Throwable) {
            return $value;
        }
        return is_string($out) && $out !== '' ? $out : $value;
    }
}
