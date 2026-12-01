<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Account;

use FWK\Controllers\Account\CompanyStructureController as FWKCompanyStructureController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\CompanyAccountRedirectTrait;
use SDK\Dtos\Common\Route;

/**
 * The company structure (ACCOUNT_COMPANY_STRUCTURE) goes to its section of the MagicFront account page when the
 * published page has it ({@see CompanyAccountRedirectTrait}, #4510). Otherwise LogiCommerce's own controller, as
 * before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Account
 */
class CompanyStructureController extends FWKCompanyStructureController {

    use CompanyAccountRedirectTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->goToCompanyAccountSection($route);
    }
}
