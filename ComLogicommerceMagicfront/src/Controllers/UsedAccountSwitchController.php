<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers;

use FWK\Controllers\UsedAccountSwitchController as FWKUsedAccountSwitchController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\CompanyAccountRedirectTrait;
use SDK\Dtos\Common\Route;

/**
 * «Switch account» (USED_ACCOUNT_SWITCH) goes to its section of the MagicFront account page when the published page
 * has it ({@see CompanyAccountRedirectTrait}, #4510). Otherwise LogiCommerce's own controller, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers
 */
class UsedAccountSwitchController extends FWKUsedAccountSwitchController {

    use CompanyAccountRedirectTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->goToCompanyAccountSection($route);
    }
}
