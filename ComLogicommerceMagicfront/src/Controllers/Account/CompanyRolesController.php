<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Account;

use FWK\Controllers\Account\CompanyRolesController as FWKCompanyRolesController;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\CompanyAccountRedirectTrait;
use SDK\Dtos\Common\Route;

/**
 * The company's roles (ACCOUNT_COMPANY_ROLES) goes to its section of the MagicFront account page when the published
 * page has it ({@see CompanyAccountRedirectTrait}, #4510). Otherwise LogiCommerce's own controller, as before.
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Account
 */
class CompanyRolesController extends FWKCompanyRolesController {

    use CompanyAccountRedirectTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->goToCompanyAccountSection($route);
    }
}
