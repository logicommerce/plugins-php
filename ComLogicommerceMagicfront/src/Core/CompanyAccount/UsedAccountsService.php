<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\ElementCollection;
use SDK\Services\Parameters\Groups\Account\RegisteredUsersMeAccountsParametersGroup;

/**
 * `page.service.usedAccounts` of usedAccountSwitch@1 (E22 phase 9, #4510): the accounts the user can use, as
 * LogiCommerce's «switch account» page asks for them (`UsedAccountSwitchController`), the SDK's `RegisteredUserAccount`s
 * as they come (#8998, request 451 · 3), and the account in use (`usedAccountId`, 0 when unknown), which LogiCommerce
 * leaves out of its list and the widget shows marked.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
class UsedAccountsService {

    use WidgetServiceTrait;

    /**
     * @return array{items: array, usedAccountId: int, userId: int}|null null when the API did not answer: the widget
     *         then paints nothing
     */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $accounts = Loader::service(Services::ACCOUNT)->getRegisteredUsersMeAccounts(new RegisteredUsersMeAccountsParametersGroup());
        if (!$accounts instanceof ElementCollection || $accounts->getError() !== null) {
            return null;
        }
        $basket = Session::getInstance()?->getBasket();
        return [
            'items'         => $accounts->toArray()['items'] ?? [],
            'usedAccountId' => (int) ($basket?->getAccount()?->getId() ?? 0),
            'userId'        => (int) ($basket?->getRegisteredUser()?->getId() ?? 0),
        ];
    }
}
