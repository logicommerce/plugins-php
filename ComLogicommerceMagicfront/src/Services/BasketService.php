<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\Controllers\Traits\AddPluginPaymentSystemTrait;
use FWK\Core\Controllers\Traits\SetPhysicalLocationsFromDeliveries;
use FWK\Core\Resources\Language;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Session;
use FWK\Core\Resources\Utils;
use FWK\Enums\Services;
use FWK\Services\BasketService as FWKBasketService;
use FWK\ViewHelpers\Basket\Macro\BasketContent;
use FWK\ViewHelpers\Basket\Macro\Buttons;
use FWK\ViewHelpers\Basket\Macro\Deliveries;
use Plugins\ComLogicommerceMagicfront\Core\Checkout\CheckoutRoute;
use Plugins\ComLogicommerceMagicfront\Core\Providers\DtoArray;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\ElementCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Services\BatchService;
use SDK\Enums\BasketWarningCode;
use SDK\Services\Parameters\Groups\Document\PickupPointProvidersParametersGroup;

/**
 * Basket and checkout widget data, built with the same view helper macros the store's checkout uses.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class BasketService extends FWKBasketService {
    use WidgetServiceTrait;

    private const CHECKOUT_BASKET_STEP_WARNING_CODES = [
        BasketWarningCode::NEEDS_PAYMENTSYSTEM,
        BasketWarningCode::NEEDS_DELIVERY,
        BasketWarningCode::INVALID_BILLING_ADDRESS,
        BasketWarningCode::INVALID_SHIPPING_ADDRESS,
    ];

    private const CHECKOUT_BASKET_OSC_ARGUMENTS = [
        'hiddenWarningCodes' => self::CHECKOUT_BASKET_STEP_WARNING_CODES,
        'editable' => true,
        'quantityPlugin' => true,
        'saveForLater' => true,
        'mode' => BasketContent::MODE_DISCLOSURE,
    ];

    private const SHIPPINGS_PICKING = 'mffPickingDeliveries';

    private const SHIPPINGS_SHIPPING = 'mffShippingDeliveries';

    private const SHIPPINGS_SELECTED = 'mffSelectedProviderPickupPoint';

    private const SHIPPINGS_PROVIDERS = 'mffPickupPointProviders';

    /**
     * Returns the basketContent macro result for the checkoutBasket widgets, as the store's one-step checkout builds it:
     * the page fetches it once for all of them, so it takes no widget's settings and each widget narrows it in its template.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array
     */
    public function getWidgetCheckoutBasket(?PluginPage $widget): array {
        $basket = Session::getInstance()->getBasket();
        if ($basket === null) {
            return [];
        }
        // As BasketViewHelper::basketContentMacro() builds it, without the theme the whole ViewHelpers would ask for.
        $arguments = ['basket' => $basket] + self::CHECKOUT_BASKET_OSC_ARGUMENTS;
        $content = new BasketContent($arguments, Language::getInstance());
        return json_decode(json_encode(DtoArray::normalize($content->getViewParameters())), true) ?? [];
    }

    /**
     * Returns the basketContent macro result for the checkoutWarnings widget, as for the checkoutBasket one.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array
     */
    public function getWidgetCheckoutWarnings(?PluginPage $widget): array {
        return $this->getWidgetCheckoutBasket($widget);
    }

    /**
     * Returns the Buttons macro view parameters for the checkoutPlaceOrder widget, its settings named as the macro's
     * arguments.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array
     */
    public function getWidgetCheckoutPlaceOrder(?PluginPage $widget): array {
        $session = Session::getInstance();
        $basket = $session->getBasket();
        if ($basket === null) {
            return [];
        }
        $arguments = ['basket' => $basket] + self::getMacroArgumentsFromWidget(Buttons::class, $widget);
        // Not buttonsMacro(): on a widgetContent render it passes the plugin route and the button comes back empty.
        return json_decode(json_encode((new Buttons($arguments, CheckoutRoute::current()))->getViewParameters()), true) ?? [];
    }

    /**
     * Returns the payment systems, merged with their plugin properties, for the checkoutPaymentOptions widget: as the store's
     * checkout gets them (the FWK's AddPluginPaymentSystemTrait), the systems and every plugin's properties in one batch.
     *
     * @return array
     */
    public function getWidgetCheckoutPayments(): array {
        $checkout = new class {
            use AddPluginPaymentSystemTrait;

            private const PAYMENT_SYSTEMS = 'paymentSystems';

            private BasketService $basketService;

            private array $data = [];

            public function __construct() {
                $this->basketService = BasketService::getInstance();
            }

            protected function getControllerData(string $key): mixed {
                return $this->data[$key] ?? null;
            }

            public function paymentSystems(): ?ElementCollection {
                $requests = new BatchRequests();
                $this->basketService->addGetPaymentSystems($requests, self::PAYMENT_SYSTEMS);
                $this->getAddPluginsPaymentSystems($requests);
                $this->data = BatchService::getInstance()->send($requests);
                $paymentSystems = $this->data[self::PAYMENT_SYSTEMS] ?? null;
                if (!$paymentSystems instanceof ElementCollection) {
                    return null;
                }
                $this->getAddPluginsPaymentProperties($paymentSystems);
                return $paymentSystems;
            }
        };
        return $checkout->paymentSystems()?->toArray() ?? ['items' => []];
    }

    /**
     * Returns the deliveries macro result plus picker config for the shipping widgets (checkoutShippingOptions, checkoutPickupStore, checkoutPickupProvider).
     *
     * @param PluginPage|NULL $widget
     *
     * @return array
     */
    public function getWidgetCheckoutShippings(?PluginPage $widget): array {
        $requests = new BatchRequests();
        $this->addGetPhysicalLocationPickingDeliveries($requests, self::SHIPPINGS_PICKING);
        $this->addGetShippingDeliveries($requests, self::SHIPPINGS_SHIPPING);
        $this->addGetProviderPickupPointPickingDeliveriesSelectedPickupPoint($requests, self::SHIPPINGS_SELECTED);
        Loader::service(Services::ORDER)->addGetPickupPointProviders($requests, self::SHIPPINGS_PROVIDERS, $this->shippingsProviderParams($widget));
        $result = BatchService::getInstance()->send($requests);
        $deliveries = $result[self::SHIPPINGS_PICKING] ?? null;
        if ($deliveries instanceof ElementCollection) {
            $deliveries->merge($result[self::SHIPPINGS_SHIPPING] ?? null);
        } else {
            $deliveries = $result[self::SHIPPINGS_SHIPPING] ?? null;
        }
        if (!$deliveries instanceof ElementCollection) {
            return [];
        }
        $physicalLocations = $this->shippingsPhysicalLocations($deliveries);
        $deliveries->merge($result[self::SHIPPINGS_SELECTED] ?? null);
        return $this->shippingsView($widget, $deliveries, $physicalLocations, $result[self::SHIPPINGS_PROVIDERS] ?? null);
    }

    /**
     * Returns the pickup point providers parameters, scoped to the selected country when there is one.
     *
     * @param PluginPage|NULL $widget
     *
     * @return PickupPointProvidersParametersGroup
     */
    private function shippingsProviderParams(?PluginPage $widget): PickupPointProvidersParametersGroup {
        $params = new PickupPointProvidersParametersGroup();
        $this->generateParametersGroupFromWidget($params, $widget, [], ['countryCode' => Utils::getSelectedCountryId()]);
        return $params;
    }

    /**
     * Returns the apiKey property of the maps plugin.
     *
     * @return string|NULL
     */
    private function shippingsMapsApiKey(): ?string {
        $properties = Loader::service(Services::PLUGIN)->getMapsPluginProperties();
        if ($properties === null) {
            return null;
        }
        foreach ($properties->getProperties() as $property) {
            if ($property->getName() === 'apiKey') {
                return $property->getValue();
            }
        }
        return null;
    }

    /**
     * Returns the physical locations of the picking deliveries, as the store's checkout builds them.
     *
     * @param ElementCollection $deliveries
     *
     * @return ElementCollection
     */
    private function shippingsPhysicalLocations(ElementCollection $deliveries): ElementCollection {
        $controllerData = new class {
            use SetPhysicalLocationsFromDeliveries;

            private array $data = [];

            protected function setDataValue(string $key, mixed $value): void {
                $this->data[$key] = $value;
            }

            public function physicalLocations(ElementCollection $deliveries): ElementCollection {
                $this->setPhysicalLocationsFromDeliveries($deliveries, 'physicalLocations', 'defaultPhysicalLocationId');
                return $this->data['physicalLocations'];
            }
        };
        return $controllerData->physicalLocations($deliveries);
    }

    /**
     * Returns the deliveries macro result, the widget's settings named as the macro's arguments, with the pickup point
     * picker config.
     *
     * @param PluginPage|NULL $widget
     * @param ElementCollection $deliveries
     * @param ElementCollection $physicalLocations
     * @param mixed $providers
     *
     * @return array
     */
    private function shippingsView(?PluginPage $widget, ElementCollection $deliveries, ElementCollection $physicalLocations, mixed $providers): array {
        // As BasketViewHelper::deliveriesMacro() builds it.
        $view = json_decode(json_encode((new Deliveries([
            'basket' => Session::getInstance()->getBasket(),
            'deliveries' => $deliveries,
            'physicalLocations' => $physicalLocations,
            'pickupPointProviders' => $providers,
        ] + self::getMacroArgumentsFromWidget(Deliveries::class, $widget)))->getViewParameters()), true) ?? [];
        $view['pickerConfig'] = [
            'mapsApiKey' => $this->shippingsMapsApiKey(),
            'selectedCountryId' => Utils::getSelectedCountryId(),
        ];
        return $view;
    }
}
