<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Form\FormFactory;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use FWK\Services\LmsService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PaginationHelper;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Application;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Dtos\Accounts\BaseCompanyStructureTreeNode;
use SDK\Enums\AccountKey;
use SDK\Services\Parameters\Groups\Account\AccountRegisteredUsersParametersGroup;

/**
 * `page.service.companyEmployees` of companyEmployees@1 (E22 phase 9, #4510): the employees of the account in use, or of
 * the division `id` names, as LogiCommerce's employees page asks for them (`AccountRegisteredUsersController`): its
 * filters (`q`, `roleId`, `statusList`, `master`, `addedFrom`, `addedTo`, `page`, `sort`), read with its own filter
 * definitions, never from the raw query; plus the company's roles, for the role filter and the role of each employee.
 * The employees, their pagination and the roles are the SDK's answers as they come (#8998, request 451 · 3).
 *
 * `structure`, where an employee can be moved, only comes when the widget opens «move» for one employee
 * (`registeredUserId=<that user>`, as LogiCommerce's own «move» form, `AccountRegisteredUserMoveController`): the
 * company structure of the list's account, as the SDK gives it, or null when the API did not answer it (#8998, request
 * 451 · 2). Whether the shop manages roles and whether the user is a main user are in `shared`
 * (`shared.companyLicenses`, `shared.session.basket.accountRegisteredUser.master`).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
class CompanyEmployeesService {

    use WidgetServiceTrait;

    private const EMPLOYEES = 'mffCompanyEmployees';

    private const ROLES = 'mffCompanyEmployeesRoles';

    private const ACCOUNT = 'mffCompanyEmployeesAccount';

    private const STRUCTURE = 'mffCompanyEmployeesStructure';

    /**
     * Returns `page.service.companyEmployees`, its own batch ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry}:
     * `get`): the employees, the roles, the list's account and, when the widget opens «move», the structure.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL NULL when the API did not answer the employees: the widget then paints nothing, never a false
     *         «no employees»
     */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $params = RequestQuery::all(
            FilterInputFactory::getRoleIdParameter()
                + FilterInputFactory::getPaginableItemsParameter()
                + FilterInputFactory::getSortableItemsParameters('RegisteredUserSort')
                + FormFactory::getAccountRegisteredUsers()->getInputFilterParameters()
        );
        // The list's account and the employee «move» opens for are not filters of the list.
        unset($params[Parameters::ID], $params[Parameters::REGISTERED_USER_ID]);
        $division = CompanyAccountUrl::division(RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]));
        $moving = CompanyAccountUrl::employee(RequestQuery::value(
            Parameters::REGISTERED_USER_ID,
            FilterInputFactory::getRegisteredUserIdParameter()[Parameters::REGISTERED_USER_ID]
        )) !== null && LmsService::hasAdvcaRolesManagement();
        $userKeyCriteria = (string) Application::getInstance()->getEcommerceSettings()->getUserAccountsSettings()->getUserKeyCriteria();
        $request = CompanyAccountData::employeesRequest($params, $userKeyCriteria, PaginationHelper::perPage($widget));
        $idUsed = $division === null ? AccountKey::USED : (string) $division;
        $accountService = Loader::service(Services::ACCOUNT);
        $group = new AccountRegisteredUsersParametersGroup();
        $filter = $accountService->generateParametersGroupFromArray($group, $request);

        $requests = new BatchRequests();
        $this->addGetWidgetCompanyEmployees($requests, $accountService, $idUsed, $group, $moving);
        return $this->getWidgetCompanyEmployees(
            BatchService::getInstance()->send($requests),
            self::plain($filter),
            $division ?? (int) (Session::getInstance()?->getBasket()?->getAccount()?->getId() ?? 0),
            $userKeyCriteria,
            $moving
        );
    }

    /**
     * Adds the requests of one render to ONE batch: the employees, the company's roles, the list's account and, only
     * when the widget opens «move», where the employee can go.
     *
     * @param BatchRequests $requests
     * @param object $accountService the SDK's account service
     * @param string $idUsed the list's account: a division's id, or LogiCommerce's «the account in use»
     * @param object $group the list's parameters group
     * @param bool $moving whether the widget opens «move» for one employee
     */
    public function addGetWidgetCompanyEmployees(BatchRequests $requests, object $accountService, string $idUsed, object $group, bool $moving): void {
        $accountService->addGetRegisteredUsers($requests, self::EMPLOYEES, $idUsed, $group);
        $accountService->addGetCompanyRoles($requests, self::ROLES);
        $accountService->addGetAccounts($requests, self::ACCOUNT, $idUsed);
        if ($moving) {
            // Where an employee can be moved: LogiCommerce's «move» form lists the structure of the list's account.
            $accountService->addGetCompanyStructure($requests, self::STRUCTURE, $idUsed);
        }
    }

    /**
     * Returns `page.service.companyEmployees` from the batch's answers ({@see self::addGetWidgetCompanyEmployees()}), or
     * NULL when the employees did not come.
     *
     * @param array $answers the batch's answers by name
     * @param array $filter the list's applied filter, as the widget reads it back into its fields
     * @param int $accountId the list's account: the division asked for, or the account in use
     * @param string $userKeyCriteria the field the store identifies its users by: the one required when adding one
     * @param bool $moving whether the batch asked for the structure: then `structure` is there, NULL if it did not come
     *
     * @return array|NULL
     */
    public function getWidgetCompanyEmployees(array $answers, array $filter, int $accountId, string $userKeyCriteria, bool $moving): ?array {
        $employees = $answers[self::EMPLOYEES] ?? null;
        if (!$employees instanceof ElementCollection || $employees->getError() !== null) {
            return null;
        }
        $list = $employees->toArray();
        $roles = $answers[self::ROLES] ?? null;
        $account = $answers[self::ACCOUNT] ?? null;
        $out = [
            'items'           => $list['items'] ?? [],
            'pagination'      => $list['pagination'] ?? null,
            'filter'          => $filter,
            // The company's roles ([] when the API did not answer them). Adding an employee offers only the
            // COMPANY_STRUCTURE_NON_MASTER ones; editing marks the CUSTOM ones aimed at COMPANY_DIVISION_MASTER as a main
            // user's (LogiCommerce's forms).
            'roles'           => $roles instanceof ElementCollection && $roles->getError() === null ? ($roles->toArray()['items'] ?? []) : [],
            'accountId'       => $accountId,
            // The list's account: with a main user of a COMPANY the role stays the default one (LogiCommerce's forms).
            'accountType'     => is_object($account) && method_exists($account, 'getType') && method_exists($account, 'getError')
                && $account->getError() === null ? (string) $account->getType() : '',
            'userKeyCriteria' => $userKeyCriteria,
        ];
        if ($moving) {
            $structure = $answers[self::STRUCTURE] ?? null;
            $out['structure'] = $structure instanceof BaseCompanyStructureTreeNode && $structure->getError() === null ? $structure->toArray() : null;
        }
        return $out;
    }

    /** The applied filter as the widget reads it back into its fields: texts and numbers, dates as `Y-m-d`. */
    private static function plain(array $filter): array {
        $out = [];
        foreach ($filter as $key => $value) {
            if ($value instanceof \DateTimeInterface) {
                $out[$key] = $value->format('Y-m-d');
            } elseif (is_scalar($value)) {
                $out[$key] = $value;
            }
        }
        return $out;
    }
}
