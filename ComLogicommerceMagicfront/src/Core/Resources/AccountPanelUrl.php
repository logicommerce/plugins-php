<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The store's account addresses that the MagicFront account page paints as one of its sections — the addresses, the
 * orders, change the password… ({@see \Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes::PANEL}) — and
 * whether each one goes there (D7-a, zona-usuario-entera, 17-11-2026).
 *
 * They always went there, and the account menu opens its FIRST section for a key it does not know: the address of a
 * section the merchant deleted landed on another section. Now one goes there only when the published account page has
 * that section (`content.accountSections`, #4504), as the company and visitor pages already do
 * ({@see CompanyAccountUrl::section()}, {@see GuestAccountUrl::section()}); otherwise LogiCommerce serves its own page.
 *
 * Nor when the page has nothing to show the signed-in shopper who asks (decision 11 of cuenta-como-pagina, 23-11-2026: its
 * «Con sesión» face is the account menu born with no entry, `content.accountSignedInEmpty`): then none of them goes, the
 * landing neither, and LogiCommerce serves its own account until the merchant adds an entry. The caller says it only for a
 * visitor with a session: «Sin sesión» is the page's whatever «Con sesión» holds.
 *
 * As before, with nothing to tell them apart:
 * - the account landing (no section);
 * - a page published before the list existed (null);
 * - a page whose menu paints its sections as its own rows (userPanel@1): the list only ever named the sections that are
 *   pieces of the menu ({@see self::SECTION_FAMILY}), so a page without one says nothing about them.
 *
 * Pure functions over plain values: the plugin suite has no FWK/SDK bootstrap in a bare checkout.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class AccountPanelUrl {

    /** The widget family of one section of the account menu, any version: the sections the published list names. */
    public const SECTION_FAMILY = 'accountSection';

    /**
     * Whether a store's account address goes to the account page.
     *
     * @param string[]      $sections        the sections the address lands on, any of them ('' = the account landing; an
     *                                       order: its detail or, without it, the orders list)
     * @param string[]|null $accountSections the sections of the published account page
     * @param string[]      $families        the widget families of the published account page
     * @param bool          $signedInEmpty   whether the visitor has signed in and the page has nothing to show them
     */
    public static function takenOver(array $sections, ?array $accountSections, array $families, bool $signedInEmpty = false): bool {
        if ($signedInEmpty) {
            return false;
        }
        if (in_array('', $sections, true) || $accountSections === null || !in_array(self::SECTION_FAMILY, $families, true)) {
            return true;
        }
        return array_intersect($sections, $accountSections) !== [];
    }
}
