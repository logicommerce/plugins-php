<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\User;

use FWK\Controllers\User\VerifyAccountController as FWKVerifyAccountController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\GuestAccountRedirectTrait;
use SDK\Dtos\Common\Route;

/**
 * The e-mail verification link (USER_VERIFY_ACCOUNT, and ACCOUNT_VERIFY, which LogiCommerce serves with this same
 * controller, `?uniqueId=`): for a visitor who has not signed in, the e-mail is verified once and the visitor goes to
 * the «verify the e-mail» section of the MagicFront account page, told how it went, when the published page has it
 * ({@see GuestAccountRedirectTrait}, #4509). Otherwise LogiCommerce's own controller, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\User
 */
class VerifyAccountController extends FWKVerifyAccountController {

    use GuestAccountRedirectTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->goToGuestAccountSection($route);
    }
}
