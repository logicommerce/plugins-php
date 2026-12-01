<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers;

use FWK\Controllers\ChangePasswordAnonymousController as FWKChangePasswordAnonymousController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\GuestAccountRedirectTrait;

/**
 * The e-mail link to set a new password (CHANGE_PASSWORD_ANONYMOUS, `?hash=`): a visitor who has not signed in goes to
 * the «set a new password» section of the MagicFront account page, with the link, when the published page has it
 * ({@see GuestAccountRedirectTrait}, #4509). Otherwise LogiCommerce's own controller, as before.
 *
 * It goes from {@see isForbidden()}, not after the constructor: LogiCommerce's controller asks it INSIDE its
 * constructor and, without a link or with one that has expired or was used, answers forbidden and sends the visitor to
 * the sign-in page before anything else runs. The section tells the visitor itself that the link no longer works and
 * how to ask for another one, so the visitor goes there first (#6622). Everything else is LogiCommerce's check, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers
 */
class ChangePasswordAnonymousController extends FWKChangePasswordAnonymousController {

    use GuestAccountRedirectTrait;

    protected function isForbidden(): bool {
        $this->goToGuestAccountSection($this->getRoute());
        return parent::isForbidden();
    }
}
