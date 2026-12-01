<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Core\Theme\Theme;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use FWK\Services\LmsService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Application;
use SDK\Dtos\Accounts\Account;
use SDK\Dtos\Accounts\AccountEmployee;
use SDK\Dtos\Accounts\AccountTypes\CompanyDivision;
use SDK\Enums\AccountKey;
use SDK\Enums\AccountType;
use SDK\Enums\SessionUsageModeType;
use SDK\Enums\UserKeyCriteria;

/**
 * `page.divisionEdit` of companyDivisionEdit@1 (E22 phase 9, #5336): the edit form of the account the request names in
 * `id` (a division of the company, from companyStructure@1), or of the account in use without it, as LogiCommerce's
 * own account page builds it (`AccountController` + `FormFactory::getAccountEditForm`). The widget saves it the same
 * way, to LogiCommerce's UPDATE_ACCOUNT with `accountId`; whether the user may is the API's to say.
 *
 * Left out, as LogiCommerce's form leaves them out: `subscribed` (a newsletter button apart from the form, only with a
 * mailing plugin), `job` outside a company and `roleId` without the roles licence. The roles to choose from are the
 * ones `shared` already carries.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
class CompanyDivisionEditService {

    use WidgetServiceTrait;

    /** The main user's field per sign-in criterion (LogiCommerce's `UserKeyCriteria`). */
    private const KEY_FIELD = [
        UserKeyCriteria::EMAIL    => 'registeredUserEmail',
        UserKeyCriteria::PID      => 'registeredUserPId',
        UserKeyCriteria::USERNAME => 'registeredUserUsername',
    ];

    /**
     * @return array{account: array, master: array, accountFields: array, masterFields: array, readOnly: bool}|null
     *               null when the API did not answer or the store's form settings are missing: the widget paints nothing
     */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $division = CompanyAccountUrl::division(RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]));
        $accountService = Loader::service(Services::ACCOUNT);
        $account = $accountService->getAccounts($division === null ? AccountKey::USED : (string) $division);
        if (!$account instanceof Account || $account->getError() !== null) {
            return null;
        }
        $forms = Theme::getInstance()->getConfiguration()->getForms()?->getAccount();
        $accountSettings = $forms?->getFields()?->getSortFilterArrayFormFields();
        $masterSettings = $forms?->getMaster()?->getRegisteredUser()?->getFields()?->getSortFilterArrayFormFields();
        if ($accountSettings === null || $masterSettings === null) {
            return null;
        }

        $basket = Session::getInstance()->getBasket();
        $viewer = $basket->getAccountRegisteredUser();
        $basketType = $basket->getAccount()?->getType() ?? AccountType::GENERAL;
        $readOnly = $basket->getMode()?->getType() === SessionUsageModeType::SALES_AGENT_SIMULATION
            || !self::mayUpdateCompany($basket->getAccount(), $account, self::roleId($viewer));
        $employee = $account->getMaster();
        $user = $employee?->getRegisteredUser();
        $companyViewer = in_array($basketType, AccountType::getCompanyTypes(), true);
        $roles = $companyViewer && LmsService::hasAdvcaRolesManagement();
        $criterion = Application::getInstance()->getEcommerceSettings()->getUserAccountsSettings()->getUserKeyCriteria();

        return CompanyAccountData::divisionEdit(
            [
                'id'          => $account->getId(),
                'type'        => $account->getType(),
                'status'      => $account->getStatus(),
                'dateAdded'   => $account->getDateAdded()?->originalFormat() ?? '',
                'lastUsed'    => $account->getLastUsed()?->originalFormat() ?? '',
                'pId'         => $account->getPId(),
                'email'       => method_exists($account, 'getEmail') ? $account->getEmail() : '',
                'image'       => $account->getImage(),
                'description' => method_exists($account, 'getDescription') ? $account->getDescription() : '',
            ],
            [
                'gender'                 => $user?->getGender() ?? '',
                'firstName'              => $user?->getFirstName() ?? '',
                'lastName'               => $user?->getLastName() ?? '',
                'registeredUserEmail'    => $user?->getEmail() ?? '',
                'registeredUserImage'    => $user?->getImage() ?? '',
                'registeredUserUsername' => $user?->getUsername() ?? '',
                'registeredUserPId'      => $user?->getPId() ?? '',
                'birthday'               => $user?->getBirthday()?->originalFormat() ?? '',
                'job'                    => $employee instanceof AccountEmployee ? $employee->getJob() : '',
                'roleId'                 => $employee instanceof AccountEmployee ? ($employee->getRole()?->getId() ?? 0) : 0,
            ],
            self::settings($accountSettings),
            self::settings($masterSettings),
            [
                'readOnly'     => $readOnly,
                'isCompany'    => in_array($account->getType(), AccountType::getCompanyTypes(), true),
                'masterLocked' => $viewer === null || !$viewer->isMaster()
                    || $viewer->getRegisteredUserId() !== ($user?->getId() ?? -1),
                'keyField'     => self::KEY_FIELD[$criterion] ?? '',
                'roleLocked'   => ($employee?->isMaster() ?? false) && $basketType !== AccountType::COMPANY_DIVISION,
                'skipMaster'   => array_merge(['subscribed'], $companyViewer ? [] : ['job'], $roles ? [] : ['roleId']),
            ]
        );
    }

    /**
     * Whether the company itself may be edited: always, but by an employee of one of its divisions only with «edit
     * company» in their role, as LogiCommerce asks (`getAccountEditForm`). An unanswered role cannot.
     */
    private static function mayUpdateCompany(?Account $inUse, Account $edited, ?int $roleId): bool {
        if (!$inUse instanceof CompanyDivision || $inUse->getCompany()?->getId() !== $edited->getId()) {
            return true;
        }
        if ($roleId === null) {
            return false;
        }
        $role = Loader::service(Services::ACCOUNT)->getCompanyRole($roleId);
        return $role !== null && $role->getError() === null && $role->getPermissions()?->getCompanyUpdate() === true;
    }

    /** The role of the user in session: an employee's reference carries it (`EmployeeRef`), the basic one does not. */
    private static function roleId(?object $viewer): ?int {
        return $viewer !== null && method_exists($viewer, 'getRole') ? $viewer->getRole()?->getId() : null;
    }

    /**
     * @param array<string, \FWK\Core\Theme\Dtos\FormField> $fields the included fields in their order, by name
     * @return array<string, array{required: bool, regex: string}>
     */
    private static function settings(array $fields): array {
        $out = [];
        foreach ($fields as $name => $field) {
            $out[$name] = ['required' => $field->getRequired(), 'regex' => $field->getRegex()];
        }
        return $out;
    }
}
