<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Form\FormFactory;
use FWK\Core\Resources\Loader;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PaginationHelper;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\Element;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Services\Parameters\Groups\Account\CompanyRolesParametersGroup;

/**
 * `page.service.companyRoles` of companyRoles@1 (E22 phase 9, #4510): the company's roles, as LogiCommerce's roles page
 * asks for them (`CompanyRolesController`, its filters read with its own filter definitions), the SDK's answer as it
 * comes (`items`, `pagination`). Like that page, the list is the roles' headers: a role's permissions only come with its
 * detail, which the widget asks for when it opens that role to edit or duplicate it, with `id=<role>` as LogiCommerce's
 * own role page (`CompanyRoleController`): then `role` is that role as the SDK gives it, or null when the API did not
 * answer it, in the same batch as the list (#8998, request 451 · 1 and 3).
 *
 * Whether the shop has the order approval workflow is in `shared.companyLicenses`
 * ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\SharedDataProvider}).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
class CompanyRolesService {

    use WidgetServiceTrait;

    private const ROLES = 'mffCompanyRoles';

    private const ROLE = 'mffCompanyRole';

    /**
     * Returns `page.service.companyRoles`, its own batch ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry}:
     * `get`): the list, and the detail of the role the request opens.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL {items, pagination, filter, role?}; NULL when the API did not answer the list: the widget then
     *         paints nothing, never a false «no roles»
     */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $params = RequestQuery::all(
            FilterInputFactory::getPaginableItemsParameter()
                + FilterInputFactory::getSortableItemsParameters('CompanyRolesSort')
                + FormFactory::getCompanyRolesFilters()->getInputFilterParameters()
        );
        $accountService = Loader::service(Services::ACCOUNT);
        $group = new CompanyRolesParametersGroup();
        $filter = $accountService->generateParametersGroupFromArray($group, CompanyAccountData::listRequest($params, PaginationHelper::perPage($widget)));
        $roleId = CompanyAccountUrl::role(RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]));

        $requests = new BatchRequests();
        $this->addGetWidgetCompanyRoles($requests, $accountService, $group, $roleId);
        return $this->getWidgetCompanyRoles(BatchService::getInstance()->send($requests), array_filter($filter, 'is_scalar'), $roleId !== null);
    }

    /**
     * Adds the requests of one render to ONE batch: the list and, when the widget opens a role, that role's detail.
     *
     * @param BatchRequests $requests
     * @param object $accountService the SDK's account service
     * @param object $group the list's parameters group
     * @param int|NULL $roleId the role the widget opens, NULL for the list alone
     */
    public function addGetWidgetCompanyRoles(BatchRequests $requests, object $accountService, object $group, ?int $roleId): void {
        $accountService->addGetCompanyRoles($requests, self::ROLES, $group);
        if ($roleId !== null) {
            $accountService->addGetCompanyRole($requests, self::ROLE, $roleId);
        }
    }

    /**
     * Returns `page.service.companyRoles` from the batch's answers ({@see self::addGetWidgetCompanyRoles()}), or NULL
     * when the list did not come.
     *
     * @param array $answers the batch's answers by name
     * @param array $filter the list's applied filter, as the widget reads it back into its fields
     * @param bool $roleAsked whether the batch asked for a role's detail: then `role` is there, NULL if it did not come
     *
     * @return array|NULL
     */
    public function getWidgetCompanyRoles(array $answers, array $filter, bool $roleAsked): ?array {
        $roles = $answers[self::ROLES] ?? null;
        if (!$roles instanceof ElementCollection || $roles->getError() !== null) {
            return null;
        }
        $list = $roles->toArray();
        $out = [
            'items'      => $list['items'] ?? [],
            'pagination' => $list['pagination'] ?? null,
            'filter'     => $filter,
        ];
        if ($roleAsked) {
            $role = $answers[self::ROLE] ?? null;
            $out['role'] = $role instanceof Element && $role->getError() === null && method_exists($role, 'toArray') ? $role->toArray() : null;
        }
        return $out;
    }
}
