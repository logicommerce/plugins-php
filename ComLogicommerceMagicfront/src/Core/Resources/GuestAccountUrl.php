<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The store's pages of a visitor who has not signed in — ask for the password link, set a new password from the e-mail
 * link and verify the e-mail — and the section of the MagicFront account page each one goes to (E22 phase 8, #4509).
 *
 * They go there only WITHOUT a session and only when the published account page has that section
 * (`content.accountSections`, #4504). Otherwise LogiCommerce keeps serving its own page, exactly as before: with a
 * session it forbids the anonymous password change, and the verification link stays its own (agreed with the account
 * widgets, #4500); a page published before the list existed, or without the section, changes nothing.
 *
 * Nor when the store requires signing in to browse (`loginRequired`, a setting of the store in LogiCommerce's
 * management): then LogiCommerce lets a visitor without a session reach only its sign-in, register and password pages,
 * and the account page would answer «sign in to continue». Its own password pages keep working there (#6622).
 *
 * The section gets the link through LogiCommerce's own query names (`hash`, as its NewPasswordController): the cache in
 * front of the store only passes LogiCommerce's names. The e-mail is verified ONCE, by the store's address, before going
 * to the section, as LogiCommerce does it on opening the link; the section only reads how it went (`mfVerify`). Verified
 * on painting, a reload would verify twice and say it failed. A forged `mfVerify` only changes a text.
 *
 * The store's sign-in and create-account pages always went to the account page; without a session they now go there
 * only when the page can paint that form ({@see self::accessTakenOver()}, #9892).
 *
 * Pure functions over plain values: the plugin suite has no FWK/SDK bootstrap in a bare checkout.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class GuestAccountUrl {

    /** sectionKey of «ask for the password link». */
    public const LOST_PASSWORD = 'lostPassword';

    /** sectionKey of «set a new password» (the e-mail link). */
    public const NEW_PASSWORD = 'newPassword';

    /** sectionKey of «verify the e-mail». */
    public const VERIFY_ACCOUNT = 'verifyAccount';

    /** sectionKey of «sign in»: userPanel@2 opens it on its own for a visitor without a session (#9881). */
    public const LOGIN = 'login';

    /** sectionKey of «create an account». */
    public const REGISTER = 'register';

    /**
     * The widget families that paint the form to sign in, or to create an account, on an account page that has no
     * section for it: the one published before the sections paints them in its own place for a visitor without a
     * session (accountPage's «anon» slot: accountForms, or accountLogin and accountRegister), or on a page of the account
     * page's «Sin sesión» face: «Acceso y registro» (accountSignInSignUp) holds both forms in its two tabs.
     */
    public const PAINTS_ACCESS = [
        self::LOGIN => ['accountForms', 'accountSignInSignUp', 'accountLogin', 'accountLoginForm'],
        self::REGISTER => ['accountForms', 'accountSignInSignUp', 'accountRegister'],
    ];

    /** LogiCommerce's query param of the password link (FWK `Parameters::HASH`). */
    public const HASH = 'hash';

    /** LogiCommerce's query param of the e-mail verification link (FWK `Parameters::UNIQUE_ID`). */
    public const UNIQUE_ID = 'uniqueId';

    /** URL query param telling the verifyAccount section how the verification went: `ok` | `failed`. */
    public const VERIFY = 'mfVerify';

    public const VERIFY_OK = 'ok';

    public const VERIFY_FAILED = 'failed';

    /**
     * The section a guest page goes to, or null when LogiCommerce keeps serving it: a signed-in visitor, a store that
     * requires signing in, a page that is not one of these, or a published account page without that section (null =
     * published before the list existed).
     *
     * @param string|null   $section         the section of the store's page ({@see \Plugins\ComLogicommerceMagicfront\Enums\AccountRedirectRoutes::GUEST})
     * @param string[]|null $accountSections the sections of the published account page
     * @param bool          $loginRequired   whether the store requires signing in to browse ({@see VisitorSession::loginRequired()})
     */
    public static function section(?string $section, bool $signedIn, ?array $accountSections, bool $loginRequired): ?string {
        if ($signedIn || $loginRequired || $section === null || $accountSections === null || !in_array($section, $accountSections, true)) {
            return null;
        }
        return $section;
    }

    /**
     * Whether the store's sign-in or create-account page goes to the account page (#9892), as it always has, or
     * LogiCommerce serves it, as it does with «forgot your password?» when the page has no section for it. With a session
     * it goes there, unless the page has nothing to show a signed-in shopper (decision 11 of cuenta-como-pagina, 23-11-2026:
     * its account menu has no entry yet), and then LogiCommerce serves its own account. Without one it goes there only when the published account page can paint that form: it has the
     * section, or one of the widgets that paint it ({@see self::PAINTS_ACCESS}), or it was published before the list of
     * sections existed (null, as before). Otherwise the visitor would land on an account page without a way to sign in
     * or to create an account. Nor when the store requires signing in to browse: there the account page answers «sign
     * in to continue», and LogiCommerce's own sign-in and register pages are the ones it lets through (#6622).
     *
     * @param string        $section         {@see self::LOGIN} or {@see self::REGISTER}
     * @param string[]|null $accountSections the sections of the published account page
     * @param string[]      $families        the widget families of the published account page
     * @param bool          $signedInEmpty   whether the page has nothing to show a signed-in shopper
     */
    public static function accessTakenOver(string $section, bool $signedIn, bool $loginRequired, ?array $accountSections, array $families,
        bool $signedInEmpty = false): bool {
        if ($signedIn) {
            return !$signedInEmpty;
        }
        if ($loginRequired) {
            return false;
        }
        if ($accountSections === null || in_array($section, $accountSections, true)) {
            return true;
        }
        return array_intersect(self::PAINTS_ACCESS[$section] ?? [], $families) !== [];
    }

    /**
     * The account page query of a guest section: the password link goes on as `hash`, and the verification as how it
     * went.
     *
     * @param string    $hash     newPassword only: the password link, as LogiCommerce's filter hands it over
     * @param bool|null $verified verifyAccount only: whether LogiCommerce verified the e-mail
     */
    public static function panelQuery(string $section, string $hash = '', ?bool $verified = null): string {
        $out = 'mfPanel=' . rawurlencode($section);
        if ($section === self::NEW_PASSWORD) {
            if ($hash !== '') {
                $out .= '&' . self::HASH . '=' . rawurlencode($hash);
            }
        } elseif ($section === self::VERIFY_ACCOUNT) {
            $out .= '&' . self::VERIFY . '=' . ($verified === true ? self::VERIFY_OK : self::VERIFY_FAILED);
        }
        return $out;
    }

    /**
     * A link code (`hash`, `uniqueId`) as LogiCommerce's filter hands it over (the controller's request params, never
     * the raw query string): the text, or '' when it is missing or the filter rejected it.
     */
    public static function code(mixed $raw): string {
        return is_string($raw) ? $raw : '';
    }

    /**
     * `page.passwordReset` of the newPassword section: the link and whether LogiCommerce still accepts it. Without a
     * link, not valid, and LogiCommerce is not asked.
     *
     * @param callable $accepts fn(string $hash): bool — LogiCommerce's check of the link (`validateRecoverPasswordHash`)
     * @return array{hash: string, valid: bool}
     */
    public static function passwordReset(string $hash, callable $accepts): array {
        return ['hash' => $hash, 'valid' => $hash !== '' && $accepts($hash) === true];
    }
}
