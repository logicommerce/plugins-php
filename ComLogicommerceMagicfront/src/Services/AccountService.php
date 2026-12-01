<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Session;
use FWK\Enums\Parameters;
use FWK\Services\AccountService as FWKAccountService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Resources\BatchRequests;
use SDK\Enums\AccountKey;

/**
 * Account data for the account widgets: what their requests need beyond the widget's settings and the request.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class AccountService extends FWKAccountService {
    use WidgetServiceTrait;

    /**
     * Adds the request of the session registered user's record in the current account, when the session has both.
     *
     * @param BatchRequests $requests
     * @param string $batchName
     */
    public function addGetWidgetRegisteredUserData(BatchRequests $requests, string $batchName): void {
        $basket = Session::getInstance()->getBasket();
        $account = $basket->getAccount();
        $ru = $basket->getRegisteredUser();
        if ($account !== null && $ru !== null) {
            $this->addGetRegisteredUsersWithRegisteredId($requests, $batchName, (string) $account->getId(), $ru->getId());
        }
    }

    /**
     * Returns whose orders `page.service.orders` asks for, `idUsed` of the SDK's addGetOrders: the division the request
     * names as `id` (`?mfPanel=orders&id=<division>`, the link of companyStructure@1 with `ordersByDivision`, and where
     * LogiCommerce's `/accounts/<id>/orders` goes, #5243), else the account in use. As LogiCommerce's own
     * OrdersController with its route id: the id is read with the FWK's filter of an id and only a positive one counts
     * ({@see CompanyAccountUrl::division()}: `used`, 0, a negative, text or a list read as the account in use), and
     * whether the buyer may see that account's orders is the API's to decide, with the buyer's session: a refused
     * account answers an error and the widget gets no orders, never someone else's.
     *
     * @return array{idUsed: string}
     */
    public function getWidgetOrdersPath(): array {
        $division = CompanyAccountUrl::division(RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]));
        return ['idUsed' => $division === null ? AccountKey::USED : (string) $division];
    }
}
