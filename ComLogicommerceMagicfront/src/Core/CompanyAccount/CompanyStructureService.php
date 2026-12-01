<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\CompanyAccount;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Core\Theme\Theme;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CompanyAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Dtos\Accounts\BaseCompanyStructureTreeNode;
use SDK\Enums\AccountKey;
use SDK\Services\Parameters\Groups\Account\CompanyStructureParametersGroup;

/**
 * `page.service.companyStructure` of companyStructure@1 (E22 phase 9, #4510): the company's divisions as a tree, as
 * LogiCommerce's structure page asks for them (`CompanyStructureController`), the SDK's tree as it comes in `root`
 * (#8998, request 451 · 3). A node the API sent without its divisions says `hasSubCompanyDivisionsToLoad`; the widget
 * asks for them through the widget's own content request with `id=<that division>`, and gets that division's tree as
 * the root. LogiCommerce's own «load more» posts to an address its framework does not serve, so there is nothing of its
 * to reuse.
 *
 * A node whose divisions come in pages has more than one page in `subCompanyDivisions.pagination` (#5243); the next page
 * is the same request with `page=<n>` next to `id=<that division>`, and pages that division's own divisions.
 * `ordersByDivision` tells the widget
 * this plugin serves a division's orders at `?mfPanel=orders&id=<division>`, so it may offer them.
 *
 * `divisionCreate` (#5336): the fields to add a division, from the store's form settings, as LogiCommerce's own «add
 * division» form takes them ({@see CompanyAccountData::divisionCreate()}). Countries, the place mode and the roles are
 * already in `shared`. Without those settings it is left out, and the widget offers no «add division».
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\CompanyAccount
 */
class CompanyStructureService {

    use WidgetServiceTrait;

    /**
     * @return array{root: array, currentAccountId: int, requestedId: int|null, ordersByDivision: bool, divisionCreate?: array}|null
     *               null when the API did not answer: the widget then paints nothing
     */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $division = CompanyAccountUrl::division(RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]));
        $group = new CompanyStructureParametersGroup();
        $page = CompanyAccountUrl::childrenPage(
            RequestQuery::value(Parameters::PAGE, FilterInputFactory::getPaginableItemsParameter()[Parameters::PAGE]),
            $division
        );
        if ($page !== null) {
            $group->setPage($page);
        }
        $tree = Loader::service(Services::ACCOUNT)->getCompanyStructure(
            $division === null ? AccountKey::USED : (string) $division,
            $group
        );
        if (!$tree instanceof BaseCompanyStructureTreeNode || $tree->getError() !== null) {
            return null;
        }
        $out = [
            'root'             => $tree->toArray(),
            'currentAccountId' => (int) (Session::getInstance()?->getBasket()?->getAccount()?->getId() ?? 0),
            'requestedId'      => $division,
            'ordersByDivision' => true,
        ];
        $create = self::divisionCreate();
        if ($create !== null) {
            $out['divisionCreate'] = $create;
        }
        return $out;
    }

    /** The «add division» fields from the store's form settings, or null when the theme does not say. */
    private static function divisionCreate(): ?array {
        try {
            $forms = Theme::getInstance()->getConfiguration()->getForms();
            $account = $forms?->getAccount();
            $division = $account?->getCompanyDivision();
            $master = $account?->getMaster()?->getRegisteredUser()?->getFields();
            $invoicing = $division?->getInvoicingFields();
            $general = $division?->getGeneralFields()?->getFormGeneralFields();
            if ($master === null || $invoicing === null || $general === null) {
                return null;
            }
            return CompanyAccountData::divisionCreate(
                self::settings($master->getSortFilterArrayFormFields()),
                self::settings($invoicing->getSortFilterArrayFormFields()),
                self::settings($general->getSortFilterArrayFormFields()),
                $forms->getUseCaptcha()?->getAccountCompanyDivisionCreate() === true
            );
        } catch (\Throwable) {
            return null;
        }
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
