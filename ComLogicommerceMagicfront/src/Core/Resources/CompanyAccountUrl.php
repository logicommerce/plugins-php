<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The store's company pages — employees, roles, company structure and «switch account» — and the section of the
 * MagicFront account page each one goes to (E22 phase 9, #4510).
 *
 * They go there only when the published account page has that section (`content.accountSections`, #4504): a company
 * page left out of the account page keeps LogiCommerce's own, as before. The account sub-routes of
 * {@see \Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes::PANEL} follow the same rule since D7-a
 * ({@see AccountPanelUrl}); these sections, besides, were born empty in pages published before phase 9.
 *
 * The division the store's address names (its route id) goes on as `id`, LogiCommerce's own query
 * name: the cache in front of the store only passes LogiCommerce's names.
 *
 * Pure functions over plain values: the plugin suite has no FWK/SDK bootstrap in a bare checkout.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class CompanyAccountUrl {

    /** sectionKey of the company's employees. */
    public const EMPLOYEES = 'employees';

    /** sectionKey of the company's roles. */
    public const COMPANY_ROLES = 'companyRoles';

    /** sectionKey of the company structure. */
    public const COMPANY_STRUCTURE = 'companyStructure';

    /** sectionKey of the orders list (#5243: a division's orders, with `id`). */
    public const ORDERS = 'orders';

    /** sectionKey of «switch account». */
    public const USED_ACCOUNT_SWITCH = 'usedAccountSwitch';

    /** LogiCommerce's query param of an id (FWK `Parameters::ID`): here, the division whose data the section shows. */
    public const ID = 'id';

    /**
     * The section a company page goes to, or null when LogiCommerce keeps serving it: a page that is not one of these,
     * or a published account page without that section (null = published before the list existed).
     *
     * @param string|null   $section         the section of the store's page ({@see \Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes::COMPANY})
     * @param string[]|null $accountSections the sections of the published account page
     */
    public static function section(?string $section, ?array $accountSections): ?string {
        if ($section === null || $accountSections === null || !in_array($section, $accountSections, true)) {
            return null;
        }
        return $section;
    }

    /**
     * The account page query of a company section, with the division the store's address names, if any.
     *
     * @param string $routeId the id of the store's address (the division of its employees page), '' when it has none
     */
    public static function panelQuery(string $section, string $routeId = ''): string {
        $out = 'mfPanel=' . rawurlencode($section);
        $division = self::division($routeId);
        return $division === null ? $out : $out . '&' . self::ID . '=' . $division;
    }

    /**
     * The page of a division's divisions asked for (`page=` with `id=`, #5243): a page after the first, only together
     * with a division. Without one, `page` belongs to whatever else the address lists and the tree is not paged.
     */
    public static function childrenPage(mixed $raw, ?int $division): ?int {
        if ($division === null) {
            return null;
        }
        $page = is_int($raw) ? $raw : (is_string($raw) && ctype_digit($raw) && strlen($raw) <= 9 ? (int) $raw : 0);
        return $page > 1 ? $page : null;
    }

    /**
     * The division asked for: a positive account id, as LogiCommerce's filter hands it over (an int, or its text),
     * or null for the account in use (missing, rejected by the filter, `used`, 0 or anything else).
     */
    public static function division(mixed $raw): ?int {
        return self::positiveId($raw);
    }

    /**
     * The role whose detail the roles section asks for (`id`, as LogiCommerce's own role page, #8998): a positive id
     * as LogiCommerce's filter hands it over, or null.
     */
    public static function role(mixed $raw): ?int {
        return self::positiveId($raw);
    }

    /**
     * The employee the employees section opens «move» for (`registeredUserId`, as LogiCommerce's own «move» form,
     * #8998): a positive id as LogiCommerce's filter hands it over, or null.
     */
    public static function employee(mixed $raw): ?int {
        return self::positiveId($raw);
    }

    private static function positiveId(mixed $raw): ?int {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }
        if (is_string($raw) && ctype_digit($raw) && strlen($raw) <= 18) {
            $id = (int) $raw;
            return $id > 0 ? $id : null;
        }
        return null;
    }
}
