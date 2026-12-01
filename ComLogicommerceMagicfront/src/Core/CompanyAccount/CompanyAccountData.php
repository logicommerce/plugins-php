<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

/**
 * The requests of the company sections' lists and the fields of their forms (E22 phase 9, #4510, #5336): the lists
 * (roles, employees) asked as LogiCommerce's own pages ask for them, and the store's form settings as the widgets read
 * them. The sections' data itself is the SDK's answer as it comes (`toArray()`, #8998, request 451 · 3).
 *
 * Pure functions over plain values: the plugin suite has no FWK/SDK bootstrap in a bare checkout.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
final class CompanyAccountData {

    /** LogiCommerce's parameter names of the division form's place fields (FWK `Parameters`). */
    private const LOCATION = 'location';
    private const ADDRESS = 'address';
    private const COUNTRY = 'country';

    /** The account's fields LogiCommerce shows and never edits, and those only a company's account has. */
    private const SHOWN_ONLY_FIELDS = ['type', 'status', 'dateAdded', 'lastUsed'];
    private const COMPANY_ONLY_FIELDS = ['email', 'description'];
    /**
     * Fields the store's form settings may include that LogiCommerce never offers in an account's form, to create a
     * division or to edit one: its form builder answers nothing for them (`FormFactory::accountFields`) and the server
     * does not take them, so a widget that showed them would send what is thrown away (#6623).
     */
    private const NOT_OFFERED_FIELDS = ['image', 'registeredUserImage'];
    private const ROLE_ID = 'roleId';

    /** LogiCommerce's query names (FWK `Parameters`) the list requests use. */
    private const Q = 'q';

    private const PER_PAGE = 'perPage';

    private const ADDED_FROM = 'addedFrom';

    private const ADDED_TO = 'addedTo';

    /** The store's `userKeyCriteria` (SDK `UserKeyCriteria`) => the field the employees search goes in. */
    private const USER_KEY_FIELDS = ['PID' => 'pId', 'EMAIL' => 'email', 'USERNAME' => 'username'];

    /**
     * The fields of one of the store's configurable forms as a widget reads them (#5336): `[{name, required, regex}]`,
     * in the order the store set, LogiCommerce's parameter names, without the ones LogiCommerce never offers there
     * ({@see self::NOT_OFFERED_FIELDS}). `$required` are required whatever the store set, and
     * with `$countryAfterLocation` a required `country` goes right after `location`: both as LogiCommerce's own form
     * builds them (`FormFactory::getAccountCompanyDivisionCreate`).
     *
     * @param array<string, array{required?: mixed, regex?: mixed}> $settings field name => its setting, only the included
     *                                                                       ones and in their order (`getSortFilterArrayFormFields`)
     * @param string[] $required
     * @return array<int, array{name: string, required: bool, regex: string}>
     */
    public static function formFields(array $settings, array $required = [], bool $countryAfterLocation = false): array {
        $out = [];
        foreach ($settings as $name => $setting) {
            if (!is_string($name) || $name === '' || in_array($name, self::NOT_OFFERED_FIELDS, true)) {
                continue;
            }
            $setting = self::map($setting);
            $out[] = [
                'name'     => $name,
                'required' => in_array($name, $required, true) || ($setting['required'] ?? null) === true,
                'regex'    => self::text($setting['regex'] ?? null),
            ];
            if ($countryAfterLocation && $name === self::LOCATION) {
                $out[] = ['name' => self::COUNTRY, 'required' => true, 'regex' => ''];
            }
        }
        return $out;
    }

    /**
     * The fields to create a division, `page.companyStructure.divisionCreate` (#5336): its main user's (the store's
     * registered user fields for a company's main user), its invoicing and its general fields. LogiCommerce joins the
     * last two in one list, where a field in both appears once, in the invoicing place, with the general setting; it is
     * kept so here. The images are not offered ({@see self::formFields()}). `location` and `address` are always required there, and `country` follows `location`.
     *
     * @param array $master    the main user's settings ({@see self::formFields()})
     * @param array $invoicing the division's invoicing settings
     * @param array $general   the division's general settings
     * @return array{masterFields: array, invoicingFields: array, generalFields: array, captcha: bool}
     */
    public static function divisionCreate(array $master, array $invoicing, array $general, bool $captcha): array {
        $joined = array_merge($invoicing, $general);
        $required = [self::LOCATION, self::ADDRESS];
        return [
            'masterFields'    => self::formFields($master),
            'invoicingFields' => self::formFields(array_intersect_key($joined, $invoicing), $required, true),
            'generalFields'   => self::formFields(array_diff_key($joined, $invoicing), $required, true),
            'captcha'         => $captcha,
        ];
    }

    /**
     * The edit form of one of the company's accounts, `page.divisionEdit` (#5336), with LogiCommerce's own rules
     * (`FormFactory::getAccountEditForm`):
     *  - the account's fields in the store's order; type, status, date added and last used are shown, never edited;
     *    email and description only for a company's account;
     *  - its main user's fields; only that user may edit them (`masterLocked` otherwise), and the field the store
     *    signs users in with (`keyField`) is required and never edited here;
     *  - `readOnly`: nothing is edited (a sales agent simulating, or the company itself without «edit company»).
     * The values go in `account` and `master` under the same name as their field, so the form is filled by name.
     *
     * @param array $accountValues field name => value, plus `id`
     * @param array $masterValues  field name => value
     * @param array $accountSettings the account's field settings ({@see self::formFields()})
     * @param array $masterSettings  the main user's field settings
     * @param array{readOnly?: bool, isCompany?: bool, masterLocked?: bool, keyField?: string, roleLocked?: bool,
     *              skipMaster?: string[]} $rules skipMaster: main user's fields LogiCommerce does not offer here
     * @return array{account: array, master: array, accountFields: array, masterFields: array, readOnly: bool}
     */
    public static function divisionEdit(array $accountValues, array $masterValues, array $accountSettings, array $masterSettings, array $rules): array {
        $readOnly = ($rules['readOnly'] ?? false) === true;
        $isCompany = ($rules['isCompany'] ?? false) === true;
        $masterLocked = $readOnly || ($rules['masterLocked'] ?? true) !== false;
        $keyField = is_string($rules['keyField'] ?? null) ? $rules['keyField'] : '';
        $skip = is_array($rules['skipMaster'] ?? null) ? $rules['skipMaster'] : [];
        $account = ['id' => (int) ($accountValues['id'] ?? 0)];
        $accountFields = [];
        foreach (self::formFields($accountSettings) as $field) {
            $name = $field['name'];
            if (!$isCompany && in_array($name, self::COMPANY_ONLY_FIELDS, true)) {
                continue;
            }
            $field['disabled'] = $readOnly || in_array($name, self::SHOWN_ONLY_FIELDS, true);
            $accountFields[] = $field;
            $account[$name] = self::formValue($accountValues[$name] ?? null);
        }
        $master = [];
        $masterFields = [];
        foreach (self::formFields($masterSettings) as $field) {
            $name = $field['name'];
            if (in_array($name, $skip, true)) {
                continue;
            }
            $isKey = $name === $keyField;
            $field['required'] = $field['required'] || $isKey;
            $field['disabled'] = $masterLocked || $isKey || ($name === self::ROLE_ID && ($rules['roleLocked'] ?? false) === true);
            $masterFields[] = $field;
            $master[$name] = self::formValue($masterValues[$name] ?? null);
        }
        return [
            'account'       => $account,
            'master'        => $master,
            'accountFields' => $accountFields,
            'masterFields'  => $masterFields,
            'readOnly'      => $readOnly,
        ];
    }

    /** A form value as the widget gets it: a scalar as it is, anything else ''. */
    private static function formValue(mixed $value): string|int|float|bool {
        return is_scalar($value) ? $value : '';
    }

    /**
     * The request of a list (roles, employees) from the query, as LogiCommerce's own pages build it: its filtered
     * parameters without the empty ones (null, or `-`, «any» in its selects), and the page size of the widget's pager,
     * which wins over the query, as the theme's list settings win over it in LogiCommerce.
     *
     * @param array    $params  the query read with LogiCommerce's filters for that list
     * @param int|null $perPage the widget's page size ({@see \Plugins\ComLogicommerceMagicfront\Core\Resources\PaginationHelper}), null = the API's
     */
    public static function listRequest(array $params, ?int $perPage): array {
        $request = array_filter($params, static fn(mixed $value): bool => $value !== null && $value !== '-');
        if ($perPage !== null && $perPage > 0) {
            $request[self::PER_PAGE] = $perPage;
        }
        return $request;
    }

    /**
     * The request of the employees list ({@see self::listRequest()}), with the text search sent as the field the store
     * identifies its users by (`userKeyCriteria`: PID, EMAIL or USERNAME) and the dates as dates, as LogiCommerce's
     * `AccountRegisteredUsersController` does. A search with an unknown criterion is dropped, as there.
     */
    public static function employeesRequest(array $params, string $userKeyCriteria, ?int $perPage): array {
        $request = self::listRequest($params, $perPage);
        foreach ([self::ADDED_FROM, self::ADDED_TO] as $key) {
            if (isset($request[$key]) && is_string($request[$key]) && $request[$key] !== '') {
                try {
                    $request[$key] = new \DateTime($request[$key]);
                } catch (\Throwable) {
                    unset($request[$key]);
                }
            }
        }
        if (isset($request[self::Q]) && $request[self::Q] !== '') {
            $field = self::USER_KEY_FIELDS[$userKeyCriteria] ?? null;
            if ($field !== null) {
                $request[$field] = $request[self::Q];
            }
        }
        unset($request[self::Q]);
        return $request;
    }

    private static function map(mixed $value): array {
        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): string {
        return is_string($value) ? $value : '';
    }
}
