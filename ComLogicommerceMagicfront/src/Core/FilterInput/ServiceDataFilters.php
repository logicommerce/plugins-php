<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\FilterInput;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Enums\Parameters;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use SDK\Enums\OrderSort;
use SDK\Enums\OrderStatus;

/**
 * The request's parameters each `page.service` list takes, and their defaults, as the FWK's FilterInputFactory gives a
 * controller its own: [filters (name => FilterInput), defaults (name => value)]. The widget's settings go between them
 * ({@see \Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait::generateParametersGroupFromWidget()}).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\FilterInput
 */
abstract class ServiceDataFilters {

    /**
     * Returns the parameters the orders take (page, sort, dates, status, whose orders), newest first.
     *
     * @return array
     */
    public static function orders(): array {
        return [
            FilterInputFactory::getSortableItemsParameters('OrderSort') + [
                Parameters::PAGE => RequestQuery::positiveInt(),
                Parameters::ADDED_FROM => RequestQuery::exact(),
                Parameters::ADDED_TO => RequestQuery::exact(),
                Parameters::ONLY_CREATED_BY_ME => RequestQuery::flag(),
                Parameters::INCLUDE_SUBCOMPANY_STRUCTURE => RequestQuery::flag(),
                // Status names, as the order widgets send them and the FWK's account form declares them.
                Parameters::STATUS_ID_LIST => RequestQuery::oneOf(OrderStatus::getServiceValidStatuses()),
            ],
            [Parameters::SORT => OrderSort::DATE . '.DESC'],
        ];
    }

    /**
     * Returns the parameters the Summary's last order takes: none of the request (the filters, the page or the sort of
     * «My orders» do not change which is the last one), and one order, newest first.
     *
     * @return array
     */
    public static function lastOrder(): array {
        return [[], [Parameters::PER_PAGE => 1, Parameters::SORT => OrderSort::DATE . '.DESC']];
    }

    /**
     * Returns the parameters the sales agent's customers take (search, subordinates, dates, page), the last seven
     * days without the subordinates.
     *
     * @return array
     */
    public static function salesAgentCustomers(): array {
        [$filters, $defaults] = self::salesAgentSales();
        return [
            $filters + [Parameters::Q => RequestQuery::text(), Parameters::INCLUDE_SUBORDINATES => RequestQuery::flag()],
            $defaults + [Parameters::INCLUDE_SUBORDINATES => false],
        ];
    }

    /**
     * Returns the parameters the sales agent's sales take (dates, page), the last seven days.
     *
     * @return array
     */
    public static function salesAgentSales(): array {
        $today = new \DateTime('now', new \DateTimeZone(date_default_timezone_get()));
        return [
            [
                Parameters::PAGE => RequestQuery::positiveInt(),
                Parameters::FROM_DATE => RequestQuery::exact(),
                Parameters::TO_DATE => RequestQuery::exact(),
            ],
            [Parameters::FROM_DATE => (clone $today)->modify('-7 days'), Parameters::TO_DATE => $today],
        ];
    }

    /**
     * Returns the parameters the rows of a shopping list take (sort, search).
     *
     * @return array
     */
    public static function shoppingListRows(): array {
        return [FilterInputFactory::getSortableItemsParameters('ShoppingListRowsSort') + [Parameters::Q => RequestQuery::text()], []];
    }

    /**
     * Returns the parameters of an account list the widgets show whole, without paginator (the products saved for
     * later, the reward points, the vouchers): none of the request, and the largest page the API gives (100), so the
     * list is not cut at the API's default page without a word (G-20, 05-11-2026). A widget setting or a `pagination`
     * piece named `perPage` still wins.
     *
     * @return array
     */
    public static function wholeList(): array {
        return [[], [Parameters::PER_PAGE => self::LARGEST_PAGE]];
    }

    /** The largest page the API accepts (PaginableItemsParametersValidatorTrait::validatePerpage). */
    public const LARGEST_PAGE = 100;
}
