<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry;
use SDK\Core\Dtos\ElementCollection;

/**
 * Attaches MagicFront's sample customer (`GET /samples/account`, #4502) to the account page in the editor canvas: the
 * same `page.service.*` keys the store fills from the API ({@see
 * \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry}), each data type marked in `page.loadedData`,
 * and who is looking in `page.accountViewer`. An account piece then reads the same variable in the canvas as in the
 * store, in the situation the editor chose in «Who is looking?».
 *
 * A data type the sample does not carry (a visit without session carries none) is neither set nor marked: the piece
 * sees «not loaded». An empty account carries every list EMPTY, so the piece sees «loaded and empty».
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class AccountSample {

    /** Who is looking: `page.accountViewer`, marked as 'viewer' in `page.loadedData` (null = without session). */
    public const VIEWER = 'viewer';

    /** The sample's `page.serviceRequest`: what each sample list was asked with, by key. */
    private const SERVICE_REQUEST = 'serviceRequest';

    /**
     * Returns the setter batches for $sample: one for each `page.service` key it carries, marked in `page.loadedData`.
     *
     * @param array $sample
     *
     * @return array
     */
    public static function assignments(array $sample): array {
        $batches = [];
        foreach (ServiceDataRegistry::keys() as $key) {
            if (is_array($sample[$key] ?? null)) {
                $batches[] = ['addService' => [$key => $sample[$key]], 'addLoadedData' => $key];
            }
        }
        if (is_array($sample[self::SERVICE_REQUEST] ?? null)) {
            $batches[] = ['addServiceRequest' => $sample[self::SERVICE_REQUEST]];
        }
        if (array_key_exists(self::VIEWER, $sample)) {
            $viewer = $sample[self::VIEWER];
            $batches[] = ['setAccountViewer' => is_array($viewer) ? $viewer : null, 'addLoadedData' => self::VIEWER];
        }
        return $batches;
    }

    /**
     * Attaches $sample onto every page in $pages, recursively. A null collection or an empty sample does nothing.
     *
     * @param ElementCollection|NULL $pages
     * @param array $sample
     */
    public static function attach(?ElementCollection $pages, array $sample): void {
        if ($pages === null) {
            return;
        }
        foreach (self::assignments($sample) as $batch) {
            PageRelationResolver::attachWidgetData($pages, $batch);
        }
    }
}
