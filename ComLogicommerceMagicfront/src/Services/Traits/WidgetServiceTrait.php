<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services\Traits;

use FWK\Enums\Parameters;
use Plugins\ComLogicommerceMagicfront\Core\Resources\PaginationHelper;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use SDK\Core\Services\Parameters\Groups\ParametersGroup;

/**
 * What every service of the plugin has: its own instance, and the parameters groups and view helper macro arguments
 * filled from the widget, as the FWK controllers and the store's templates fill them from the theme and the request.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services\Traits
 */
trait WidgetServiceTrait {

    private static ?self $instance = null;

    /**
     * Returns the plugin's own instance: the FWK registry keeps only the FWK service.
     *
     * @return self
     */
    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Fills the parameters group and returns the values applied. In order, each one over the one before: $defaults,
     * the widget's settings, the perPage of its pagination piece, and the request's parameters $filters let through.
     * A value goes in only when the group has its setter, named as the setting or the parameter, and it is of the
     * setter's type: one that is not keeps the value before it.
     *
     * @param ParametersGroup $parametersGroup
     * @param PluginPage|NULL $widget
     * @param array $filters parameter name => FilterInput
     * @param array $defaults
     *
     * @return array
     */
    public function generateParametersGroupFromWidget(ParametersGroup &$parametersGroup, ?PluginPage $widget, array $filters = [], array $defaults = []): array {
        $layers = [$defaults];
        if ($widget !== null) {
            $layers[] = $widget->getModuleSettings();
            $layers[] = [Parameters::PER_PAGE => PaginationHelper::perPage($widget)];
        }
        $request = [];
        foreach ($filters as $name => $filter) {
            $request[$name] = RequestQuery::value($name, $filter);
        }
        $layers[] = $request;
        $values = [];
        foreach ($layers as $layer) {
            foreach ($layer as $name => $value) {
                $setter = 'set' . ucfirst((string) $name);
                if ($value === null || $value === '' || !method_exists($parametersGroup, $setter)) {
                    continue;
                }
                $type = (new \ReflectionMethod($parametersGroup, $setter))->getParameters()[0]->getType()?->getName();
                $typed = self::typedValue($type, (string) $name, $value);
                if ($typed !== null) {
                    $values[$name] = $typed;
                }
            }
        }
        return $this->generateParametersGroupFromArray($parametersGroup, $values);
    }

    /**
     * Returns the arguments of a view helper macro (BasketContent, Deliveries, Buttons…): $defaults, and over them the
     * widget's settings named as an argument of the macro, of its type. A macro refuses an argument it does not have,
     * so a setting of another name stays out; one of an object argument (the basket, the deliveries) too: the data is
     * the service's.
     *
     * @param string $macro
     * @param PluginPage|NULL $widget
     * @param array $defaults
     *
     * @return array
     */
    public static function getMacroArgumentsFromWidget(string $macro, ?PluginPage $widget, array $defaults = []): array {
        $arguments = $defaults;
        foreach ($widget?->getModuleSettings() ?? [] as $name => $value) {
            $property = property_exists($macro, (string) $name) ? new \ReflectionProperty($macro, (string) $name) : null;
            if ($property === null || !$property->isPublic() || $property->isStatic() || $value === null || $value === '') {
                continue;
            }
            $type = $property->getType()?->getName();
            $typed = in_array($type, ['bool', 'int', 'float', 'string', 'array'], true) ? self::typedValue($type, (string) $name, $value) : null;
            if ($typed !== null && ($type !== 'string' || is_string($typed))) {
                $arguments[$name] = $typed;
            }
        }
        return $arguments;
    }

    /**
     * Returns the value as $type takes it, or NULL when it is not one. An end date (`addedTo`, `toDate`) is its last
     * second, any other date its first.
     *
     * @param string|NULL $type
     * @param string $name
     * @param mixed $value
     *
     * @return mixed
     */
    private static function typedValue(?string $type, string $name, mixed $value): mixed {
        if ($type === \DateTime::class) {
            $date = $value instanceof \DateTime ? $value : (is_string($value) ? RequestQuery::toDate($value) : null);
            return $date?->setTime(...(preg_match('/To$|^to[A-Z]/', $name) === 1 ? [23, 59, 59] : [0, 0, 0]));
        }
        return match ($type) {
            'int' => is_numeric($value) ? (int) $value : null,
            'float' => is_numeric($value) ? (float) $value : null,
            'bool' => is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'string' => is_scalar($value) ? (string) $value : (is_array($value) ? $value : null),
            'array' => is_array($value) ? $value : null,
            default => $value,
        };
    }
}
