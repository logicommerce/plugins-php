<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\User;

use FWK\Controllers\User\LostPasswordController as FWKLostPasswordController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\GuestAccountRedirectTrait;
use SDK\Dtos\Common\Route;

/**
 * «Forgot your password?» (USER_LOST_PASSWORD, and REGISTERED_USER_LOST_PASSWORD, which LogiCommerce serves with this
 * same controller): a visitor who has not signed in goes to the «ask for the password link» section of the MagicFront
 * account page when the published page has it ({@see GuestAccountRedirectTrait}, #4509). Otherwise LogiCommerce's own
 * controller, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\User
 */
class LostPasswordController extends FWKLostPasswordController {

    use GuestAccountRedirectTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->goToGuestAccountSection($route);
    }
}
