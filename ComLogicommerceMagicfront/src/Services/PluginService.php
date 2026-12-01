<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Services;

use FWK\Core\Resources\Session;
use FWK\Services\PluginService as FWKPluginService;
use FWK\ViewHelpers\User\Macro\PaymentCards;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\PluginProperties;
use SDK\Core\Dtos\UserPluginPaymentTokenCollection;
use SDK\Core\Resources\BatchRequests;
use SDK\Core\Resources\PluginTriggers;
use SDK\Core\Services\BatchService;
use SDK\Enums\PluginConnectorType;
use SDK\Enums\PluginEvents;
use SDK\Services\Parameters\Groups\PluginConnectorTypeParametersGroup;

/**
 * The plugin service of the plugin: the sign-in plugins and the account's payment cards.
 *
 * @package Plugins\ComLogicommerceMagicfront\Services
 */
class PluginService extends FWKPluginService {
    use WidgetServiceTrait;

    /**
     * Returns the commerce's oauth plugins, each with its properties, or NULL when the API did not answer.
     *
     * @return array|NULL
     */
    public function getWidgetAccountLogin(): ?array {
        $plugins = $this->getOauthPlugins();
        return $plugins === null ? null : $plugins->getItems();
    }

    /** Returns the reward points plugins with their properties, as the store's checkout gives them (AddPluginRewardPointsTrait); NULL when the API did not answer. */
    public function getWidgetRewardPointsPlugins(): ?array {
        $params = new PluginConnectorTypeParametersGroup();
        $params->setConnectorType(PluginConnectorType::REWARD_POINTS);
        $params->setNavigationHash(Session::getInstance()->getNavigationHash());
        $plugins = $this->getPlugins($params);
        if ($plugins === null || $plugins->getError() !== null) {
            return null;
        }
        $requests = new BatchRequests();
        foreach ($plugins->getItems() as $plugin) {
            $this->addGetPluginProperties($requests, PluginConnectorType::REWARD_POINTS . '_' . $plugin->getId(), $plugin->getId());
        }
        $results = $plugins->getItems() === [] ? [] : BatchService::getInstance()->send($requests);
        $rewardPointsPlugins = [];
        foreach ($plugins->getItems() as $plugin) {
            $properties = $results[PluginConnectorType::REWARD_POINTS . '_' . $plugin->getId()] ?? null;
            if (!$properties instanceof PluginProperties) {
                continue;
            }
            if (isset(class_implements($properties)['SDK\Core\Interfaces\PluginPropertyTriggers'])) {
                $properties->setEventResults(PluginEvents::SETTINGS, PluginTriggers::execute(PluginEvents::SETTINGS, $plugin, Session::getInstance()->getBasket()));
            }
            $rewardPointsPlugins[] = ['plugin' => $plugin, 'properties' => $properties];
        }
        return $rewardPointsPlugins;
    }

    /** Returns the express checkout plugins of the store (PayPal Express…), as the store's expressCheckout macro gets them; NULL when the API did not answer. */
    public function getWidgetExpressCheckout(): ?array {
        $plugins = $this->getExpressCheckoutPlugins();
        return $plugins === null ? null : $plugins->getItems();
    }

    /**
     * Returns the account's stored payment cards as the store's PaymentCardsController gives them: by `<module>_<plugin
     * id>`, the plugin's tokens and its properties; NULL when the API did not answer.
     *
     * @param PluginPage|NULL $widget
     *
     * @return array|NULL
     */
    public function getWidgetPaymentCards(?PluginPage $widget): ?array {
        $params = new PluginConnectorTypeParametersGroup();
        $this->generateParametersGroupFromWidget($params, $widget, [], [
            'connectorType' => PluginConnectorType::PAYMENT_SYSTEM,
            'navigationHash' => Session::getInstance()->getNavigationHash(),
        ]);
        $plugins = $this->getPlugins($params);
        if ($plugins === null || $plugins->getError() !== null) {
            return null;
        }
        $requests = new BatchRequests();
        foreach ($plugins->getItems() as $plugin) {
            $this->addGetUserPluginPaymentTokens($requests, PaymentCards::USER_PLUGIN_PAYMENT_TOKENS . '_' . $plugin->getId(), $plugin->getId());
            $this->addGetPluginProperties($requests, PaymentCards::PLUGINS_PROPERTIES . '_' . $plugin->getId(), $plugin->getId());
        }
        $results = BatchService::getInstance()->send($requests);
        $paymentCards = [];
        foreach ($plugins->getItems() as $plugin) {
            $tokens = $results[PaymentCards::USER_PLUGIN_PAYMENT_TOKENS . '_' . $plugin->getId()] ?? null;
            if ($tokens instanceof UserPluginPaymentTokenCollection) {
                $paymentCards[$tokens->getModule() . '_' . $plugin->getId()][PaymentCards::USER_PLUGIN_PAYMENT_TOKENS] = $tokens->toArray();
            }
            $properties = $results[PaymentCards::PLUGINS_PROPERTIES . '_' . $plugin->getId()] ?? null;
            if ($properties instanceof PluginProperties) {
                $paymentCards[$properties->getPluginModule() . '_' . $plugin->getId()][PaymentCards::PLUGINS_PROPERTIES] = $properties->toArray();
            }
        }
        return $paymentCards;
    }
}
