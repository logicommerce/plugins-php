<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use SDK\Services\Parameters\Groups\Blog\BlogPostParametersGroup;

/**
 * The SDK's blog post parameters with the date range written as the API reads it (#9902, F-933). The SDK writes
 * `fromDate` and `toDate` as a bare day (`Y-m-d`, `Date::DATE_FORMAT`) and the API answers «INVALID_PARAM Invalid date
 * time format», so the blog home filtered by an archive month listed nothing. The API wants a date and time with its
 * zone: both go in ATOM, as the SDK writes every other date of a parameters group.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
class BlogPostParameters extends BlogPostParametersGroup {

    public function setFromDate(\DateTime $fromDate): void {
        $this->fromDate = $fromDate->format(\DateTime::ATOM);
    }

    public function setToDate(\DateTime $toDate): void {
        $this->toDate = $toDate->format(\DateTime::ATOM);
    }

    /**
     * From the first instant of `$fromDay` to the last second of `$toDay` (`AAAA-MM-DD`, as {@see BlogLinks::dateRange()}
     * gives them), in the store's time zone: an archive month holds the posts of its last day too.
     */
    public function setDayRange(string $fromDay, string $toDay): void {
        $this->setFromDate(new \DateTime($fromDay . ' 00:00:00'));
        $this->setToDate(new \DateTime($toDay . ' 23:59:59'));
    }
}
