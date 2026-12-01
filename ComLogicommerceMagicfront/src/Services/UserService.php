<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Session;
use Plugins\ComLogicommerceMagicfront\Core\FilterInput\ServiceDataFilters;
use FWK\Enums\Parameters;
use FWK\Services\UserService as FWKUserService;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PaginationHelper;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Services\Parameters\Groups\User\ShoppingListRowsParametersGroup;

/**
 * The user service of the plugin: what the widgets read of the user API, one method for each.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class UserService extends FWKUserService {
    use WidgetServiceTrait;

    /** The largest page ShoppingListRowsParametersGroup::setPerPage accepts. */
    public const SHOPPING_LIST_PER_PAGE_ALL = 100;

    /** The most pages a list without paginator is asked for. */
    public const SHOPPING_LIST_MAX_PAGES = 20;

    private const SHOPPING_LIST_ROWS = 'shoppingListRows';


    /**
     * Adds the request of the rows of the shopping list `?id=` names (else the default one, else the first), with the
     * request's sort and search: the page asked with a paginator in the widget, else the first page of all of them.
     *
     * Returns what was asked (the list and its parameters), for the widget to read the sort and search in use from
     * `page.serviceRequest.shoppingListRows`: the store's cache can drop the query from what the template sees.
     *
     * @param BatchRequests $requests
     * @param string $batchName
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL NULL when there is no list to ask for.
     */
    public function addGetWidgetShoppingListRows(BatchRequests $requests, string $batchName, ?PluginPage $widget): ?array {
        $listId = $this->shoppingListId();
        if ($listId === 0) {
            return null;
        }
        $pageOf = $this->shoppingListPageOf($widget) ?? [self::SHOPPING_LIST_PER_PAGE_ALL, 1];
        $params = $this->shoppingListParams($widget, $pageOf[0], $pageOf[1]);
        $this->addGetShoppingListRows($requests, $batchName, $listId, $params);
        return ['shoppingListId' => $listId] + $params->toArray();
    }

    /**
     * Returns the rows of the shopping list: the page asked with a paginator in the widget, else every row (the later
     * pages asked now, {@see getShoppingListAllPages()}); NULL without a list or when the API did not answer.
     *
     * @param mixed $answer
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL
     */
    public function getWidgetShoppingListRows(mixed $answer, ?PluginPage $widget): ?array {
        $first = self::collectionArray($answer);
        if ($first === null || $this->shoppingListPageOf($widget) !== null) {
            return $first;
        }
        $listId = $this->shoppingListId();
        return self::getShoppingListAllPages($first, fn(array $numbers): array => $this->shoppingListRowsPages($listId, $widget, $numbers));
    }

    /**
     * Returns [perPage, page] for a shopping list widget with paginator, or NULL without one.
     *
     * @param int|NULL $perPage
     * @param mixed $page
     *
     * @return array|NULL
     */
    public static function getShoppingListPageOf(?int $perPage, mixed $page): ?array {
        if ($perPage === null || $perPage <= 0) {
            return null;
        }
        return [min($perPage, self::SHOPPING_LIST_PER_PAGE_ALL), is_numeric($page) ? max(1, (int) $page) : 1];
    }

    /**
     * Returns every row of a list without paginator (#4627): its first page and the later ones, up to
     * SHOPPING_LIST_MAX_PAGES, with the products and bundles they name once each and the API's first pagination; a page
     * that does not come ends the rows. NULL when the first page did not come.
     *
     * @param array|NULL $first
     * @param callable $pages
     *
     * @return array|NULL
     */
    public static function getShoppingListAllPages(?array $first, callable $pages): ?array {
        if ($first === null) {
            return null;
        }
        $rows = $first + ['items' => [], 'products' => [], 'bundles' => []];
        $last = min((int) ($first['pagination']['totalPages'] ?? 1), self::SHOPPING_LIST_MAX_PAGES);
        if ($last < 2) {
            return $rows;
        }
        $later = $pages(range(2, $last));
        for ($n = 2; $n <= $last; $n++) {
            $next = $later[$n] ?? null;
            if (!is_array($next) || ($next['items'] ?? []) === []) {
                break;
            }
            $rows['items'] = array_merge($rows['items'], $next['items']);
            $rows['products'] = self::unionById($rows['products'], $next['products'] ?? []);
            $rows['bundles'] = self::unionById($rows['bundles'], $next['bundles'] ?? []);
        }
        return $rows;
    }

    /**
     * Returns the shopping list `?id=` names when it is one of the session's lists, else the default one, else the
     * first, else 0.
     *
     * @return int
     */
    private function shoppingListId(): int {
        $lists = Session::getInstance()->getShoppingList()->getShoppingLists();
        if ($lists === null) {
            return 0;
        }
        $requested = (int) RequestQuery::value(Parameters::ID, FilterInputFactory::getIdParameter()[Parameters::ID]);
        $default = 0;
        $first = 0;
        foreach ($lists->getItems() as $list) {
            if ($requested > 0 && $list->getId() === $requested) {
                return $requested;
            }
            if ($default === 0 && $list->getDefaultOne()) {
                $default = $list->getId();
            }
            if ($first === 0) {
                $first = $list->getId();
            }
        }
        return $default !== 0 ? $default : $first;
    }

    /**
     * Returns the pages $numbers of all the list's rows, asked in one batch, by page number; NULL for a page the API did
     * not answer.
     *
     * @param int $listId
     * @param PluginPage|NULL $widget
     * @param array $numbers
     *
     * @return array
     */
    private function shoppingListRowsPages(int $listId, ?PluginPage $widget, array $numbers): array {
        $requests = new BatchRequests();
        foreach ($numbers as $n) {
            $this->addGetShoppingListRows($requests, self::SHOPPING_LIST_ROWS . $n, $listId, $this->shoppingListParams($widget, self::SHOPPING_LIST_PER_PAGE_ALL, $n));
        }
        $answers = BatchService::getInstance()->send($requests);
        $pages = [];
        foreach ($numbers as $n) {
            $pages[$n] = self::collectionArray($answers[self::SHOPPING_LIST_ROWS . $n] ?? null);
        }
        return $pages;
    }

    /**
     * Returns [perPage, page] when the widget has a paginator, else NULL.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL
     */
    private function shoppingListPageOf(?PluginPage $widget): ?array {
        return self::getShoppingListPageOf(
            PaginationHelper::perPage($widget),
            RequestQuery::value(Parameters::PAGE, FilterInputFactory::getPaginableItemsParameter()[Parameters::PAGE])
        );
    }

    /**
     * Returns the rows parameters of a page of the list: the widget's settings and the request's sort and search.
     *
     * @param PluginPage|NULL $widget
     * @param int $perPage
     * @param int $page
     *
     * @return ShoppingListRowsParametersGroup
     */
    private function shoppingListParams(?PluginPage $widget, int $perPage, int $page): ShoppingListRowsParametersGroup {
        $params = new ShoppingListRowsParametersGroup();
        $this->generateParametersGroupFromWidget($params, $widget, ...ServiceDataFilters::shoppingListRows());
        $params->setPerPage($perPage);
        $params->setPage($page);
        return $params;
    }

    /**
     * Returns $known plus the elements of $more whose id it does not have yet.
     *
     * @param array $known
     * @param array $more
     *
     * @return array
     */
    private static function unionById(array $known, array $more): array {
        $ids = array_flip(array_map(static fn(array $element): string => (string) ($element['id'] ?? ''), $known));
        foreach ($more as $element) {
            $id = (string) ($element['id'] ?? '');
            if (!isset($ids[$id])) {
                $ids[$id] = true;
                $known[] = $element;
            }
        }
        return $known;
    }

    /**
     * Returns the collection as the API gives it, or NULL when the API did not answer.
     *
     * @param mixed $collection
     *
     * @return array|NULL
     */
    private static function collectionArray(mixed $collection): ?array {
        return $collection instanceof ElementCollection && $collection->getError() === null ? $collection->toArray() : null;
    }
}
