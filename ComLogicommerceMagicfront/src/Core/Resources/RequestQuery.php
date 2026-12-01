<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

use FWK\Core\Controllers\BaseJsonController;
use FWK\Core\FilterInput\FilterInput;
use FWK\Core\FilterInput\FilterInputHandler;
use SDK\Core\Resources\Date;

/**
 * The plugin's ONE reader of the request query string (#4285) and of the fields posted to it. Every value goes
 * through an FWK {@see FilterInput}: the one the FWK declares for that parameter
 * ({@see \FWK\Core\FilterInput\FilterInputFactory}) when it has one, else
 * one of the shapes below. A value the filter rejects reads as absent, so the caller keeps its default.
 *
 * Why: a hand-written or stale URL (`?orderBy=xxx`, `?sort=<script>`, `?brandsList[]=abc`, `?category[]=-5`) reached
 * the SDK raw, its validator threw when the batch was built (S130I00002) and the store answered 500. With the filter in
 * front, the buyer gets the normal page with that parameter ignored, as the FWK's own controllers do.
 *
 * `$_GET` and `$_POST` are read here and nowhere else in the plugin: QueryReadersTest fails on any other read. A form
 * posted to the plugin's route is read the same way, field by field ({@see self::posted()}).
 *
 * Storefront only (FWK + SDK): the docker renderer does not load Core/Resources, so code under Core/Twig reaches this
 * class only behind a `class_exists(RenderMode::class)` guard.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class RequestQuery {

    private const POSTED_IDS = '/^[A-Za-z0-9_-]{1,64}(,[A-Za-z0-9_-]{1,64}){0,3}$/';

    /** A positive integer, the SDK's rule for ids and pages ({@see \SDK\Core\Services\Parameters\Validators\ParametersValidator}). */
    public static function positiveInt(): FilterInput {
        return new FilterInput([
            FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false,
            FilterInput::CONFIGURATION_FILTER_KEY_FILTER_VALIDATE_ID => FILTER_VALIDATE_INT,
            FilterInput::CONFIGURATION_FILTER_KEY_FILTER_FLAGS => ['options' => ['min_range' => 1]],
        ]);
    }

    /**
     * One of $values, or several of them comma separated (`statusIdList=INCOMING,COMPLETED`), as the FWK's own forms
     * declare their lists ({@see \FWK\Core\Form\Elements\MultiSelect}): the FWK splits the value by commas and one item
     * outside $values rejects the whole value. Case sensitive, like the FWK.
     *
     * @param list<string> $values
     */
    public static function oneOf(array $values): FilterInput {
        return new FilterInput([
            FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false,
            FilterInput::CONFIGURATION_FILTER_KEY_AVAILABLE_VALUES => $values,
        ]);
    }

    /** A yes/no flag (`1`/`0`, `true`/`false`, `on`/`off`, `yes`/`no`), validated as the FWK validates its booleans. */
    public static function flag(): FilterInput {
        return new FilterInput([
            FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false,
            FilterInput::CONFIGURATION_FILTER_KEY_FILTER_VALIDATE_ID => FILTER_VALIDATE_BOOLEAN,
        ]);
    }

    /**
     * Free text, such as a search: the FWK filter strips its tags, then decodes the entities left (`&lt;b&gt;` comes
     * back as `<b>`) and trims it. Not an escape: quotes pass, and what is written back into a page is escaped there.
     */
    public static function text(): FilterInput {
        return new FilterInput();
    }

    /**
     * A value that must arrive as sent (a token, a name, a case of an enum): rejected if the sanitizing filter would
     * change it. The FWK still strips tags, decodes entities and trims spaces before comparing
     * ({@see FilterInput::getFilterValue()}), and those changes pass without a word: `?mfToken=%20tok%20` reads `tok`.
     */
    public static function exact(): FilterInput {
        return new FilterInput([FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false]);
    }

    /** A value that matches $pattern, untouched. */
    public static function matching(string $pattern): FilterInput {
        return new FilterInput([
            FilterInput::CONFIGURATION_FILTER_KEY_ENABLE_MODIFICATION => false,
            FilterInput::CONFIGURATION_FILTER_KEY_REGEX_VALIDATE => $pattern,
        ]);
    }

    /**
     * Whether the query string carries $name at all, before any filter: lets a caller skip building the FWK filter
     * for a parameter the address does not have, on a path that also runs without the FWK (the plugins CI has only
     * the SDK, and SpecialPageExistsTest runs PluginProperties with stand-ins).
     */
    public static function has(string $name): bool {
        return array_key_exists($name, $_GET);
    }

    /** One value: null when absent, empty, sent as a list (`x[]=`) or rejected by $filter. */
    public static function value(string $name, FilterInput $filter): ?string {
        return self::filtered($_GET[$name] ?? null, $filter);
    }

    /**
     * Several single values at once, each through its own filter ({@see self::value()}), for a list page that takes the
     * FWK's whole set of filters (`FilterInputFactory`, a form's `getInputFilterParameters()`): name => value, only the
     * ones the query carries and their filter accepts. It replaces `FilterInputHandler::getFilterFilterInputs()` over
     * the query string, which takes the last item of a list (`x[]=`) where this reads none (#9737).
     *
     * @param array<string, FilterInput> $filters
     * @return array<string, string>
     */
    public static function all(array $filters): array {
        $out = [];
        foreach ($filters as $name => $filter) {
            $value = $filter instanceof FilterInput ? self::value((string) $name, $filter) : null;
            if ($value !== null) {
                $out[$name] = $value;
            }
        }
        return $out;
    }

    /**
     * A list (`x[]=a&x[]=b`, or a single `x=a`): the values $filter accepts, the rest dropped.
     *
     * @return list<string>
     */
    public static function values(string $name, FilterInput $filter): array {
        $raw = $_GET[$name] ?? null;
        $kept = [];
        foreach (is_array($raw) ? $raw : [$raw] as $item) {
            $value = self::filtered($item, $filter);
            if ($value !== null) {
                $kept[] = $value;
            }
        }
        return $kept;
    }

    /**
     * The dynamic-name parameters `<prefix>_<identifier>` (`filterOption_Color[]=Rojo`), recognised by the FWK's own
     * rule ({@see FilterInputHandler::getAvailableDinamicParam()}): identifier → the values $filter accepts. An
     * identifier $identifierFilter rejects, or one left with no value, is dropped.
     *
     * The values are not read with the FWK's {@see FilterInputHandler::getFilterFilterInputs()}: a single value
     * (`filterOption_Color=Rojo`) loses its identifier there, and next to a list of the same prefix
     * (`&filterOption_Talla[]=M`) it throws a TypeError, a 500. Here a single value counts as a list of one.
     *
     * @return array<string, list<string>>
     */
    public static function dynamic(string $prefix, FilterInput $identifierFilter, FilterInput $filter): array {
        $found = [];
        foreach (array_keys($_GET) as $key) {
            $parts = FilterInputHandler::getAvailableDinamicParam((string) $key);
            if ($parts === null || $parts[0] !== $prefix) {
                continue;
            }
            $identifier = self::filtered($parts[1], $identifierFilter);
            $values = $identifier === null ? [] : self::values((string) $key, $filter);
            if ($values !== []) {
                $found[$identifier] = $values;
            }
        }
        return $found;
    }

    /**
     * A date, `2026-10-09` or ATOM, parsed by the SDK as the FWK's own account controllers parse theirs
     * ({@see Date::create()}): null when absent or not a date. Also null when the parse rolled it over to a date the SDK
     * then refuses: `0000-00-00` becomes -0001-11-30 and `9999-99-99` the year 10007, and the SDK's validator, which
     * reads the date back with the same Date::create, threw when the batch was built (the page answered 500). A date
     * that rolls over but reads back (`2026-02-31` → 2026-03-03) is kept, as the FWK keeps it.
     */
    public static function date(string $name): ?\DateTime {
        return self::toDate(self::value($name, self::exact()));
    }

    /**
     * The date $value says, as {@see date()} reads it: null when it is not one or the SDK would refuse it.
     *
     * @param string|NULL $value
     *
     * @return \DateTime|NULL
     */
    public static function toDate(?string $value): ?\DateTime {
        $date = $value === null ? null : Date::create($value)?->getDateTime();
        if ($date === null || Date::create($date->format(Date::DATETIME_FORMAT)) === null) {
            return null;
        }
        return $date;
    }

    /**
     * The fields posted to the request, each through its filter in $filters (name → filter): the `data` object the
     * store's own forms send (the FWK's `PARAMS_FROM_POST_DATA_OBJECT`), else the fields of a plain form, else a JSON
     * body. A field $filters does not name is not read; one its filter rejects, or sent as a list, reads as absent.
     *
     * @param array<string, FilterInput> $filters
     * @return array<string, string>
     */
    public static function posted(array $filters): array {
        $fields = self::postedFields();
        $kept = [];
        foreach ($filters as $name => $filter) {
            $value = self::filtered($fields[$name] ?? null, $filter);
            if ($value !== null) {
                $kept[$name] = $value;
            }
        }
        return $kept;
    }

    /** The raw posted fields, in the first of the three shapes {@see self::posted()} reads that the request carries. */
    private static function postedFields(): array {
        $data = $_POST['data'] ?? null;
        if (is_string($data)) {
            $decoded = json_decode($data, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        if ($_POST !== []) {
            return $_POST;
        }
        $decoded = json_decode((string) file_get_contents('php://input'), true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Whether a form the store posts as JSON in `data` (the LC submits, {@see FilterInputHandler::PARAMS_FROM_POST_DATA_OBJECT})
     * carries $name switched on: the plugin reads such a field only where FWK keeps no filter for it.
     */
    public static function postedFlag(string $name): bool {
        $raw = $_POST[BaseJsonController::DATA] ?? null;
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) && !empty($data[$name]);
    }

    /**
     * A text field of a form the store posts as JSON in `data` (or, for a plain form post, the field itself), filtered by
     * $filter; null when it is absent or filters to nothing. As {@see postedFlag()}, for a field FWK keeps no filter for.
     */
    public static function postedValue(string $name, FilterInput $filter): ?string {
        $raw = $_POST[BaseJsonController::DATA] ?? null;
        $data = is_string($raw) ? json_decode($raw, true) : null;
        $value = is_array($data) && array_key_exists($name, $data) ? $data[$name] : ($_POST[$name] ?? null);
        return self::filtered($value, $filter);
    }

    /**
     * The ids a form posts in the text field $name: one, or up to four joined with commas (LC.Form joins the widget ids
     * of a form that holds more than one); empty when it is absent or not such a list.
     */
    public static function postedIds(string $name): array {
        $posted = self::postedValue($name, self::matching(self::POSTED_IDS));
        return $posted === null ? [] : explode(',', $posted);
    }

    private static function filtered(mixed $raw, FilterInput $filter): ?string {
        if ($raw === null || is_array($raw)) {
            return null;
        }
        $value = $filter->getFilterValue((string) $raw);
        return is_string($value) && $value !== '' ? $value : null;
    }
}
