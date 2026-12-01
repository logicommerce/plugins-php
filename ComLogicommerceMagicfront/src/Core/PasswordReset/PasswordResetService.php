<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\PasswordReset;

use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Loader;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Core\Resources\GuestAccountUrl;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Dtos\Catalog\Page\Page as PluginPage;
use Plugins\ComLogicommerceMagicfront\Services\Traits\WidgetServiceTrait;
use SDK\Core\Dtos\Status;

/**
 * The e-mail link of the account page's «set a new password» section (`passwordReset` widget, E22 phase 8, #4509):
 * `page.passwordReset = {hash, valid}`, the link the store's address passed on as `?hash=`
 * ({@see GuestAccountUrl::panelQuery()}) and whether LogiCommerce still accepts it, checked as LogiCommerce's own
 * ChangePasswordAnonymousController does it (`validateRecoverPasswordHash` of the url-encoded link). Without a link it is
 * not valid and LogiCommerce is not asked. The link is read through LogiCommerce's own filter for `hash`, never raw.
 *
 * A visitor who has not signed in reads it, so it is fetched without an account
 * ({@see \Plugins\ComLogicommerceMagicfront\Core\Providers\ServiceDataRegistry}: read without a session).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\PasswordReset
 */
class PasswordResetService {

    use WidgetServiceTrait;

    /** @return array{hash: string, valid: bool} */
    public function fetchForWidget(?PluginPage $widget): ?array {
        $hash = RequestQuery::value(Parameters::HASH, FilterInputFactory::getHashParameter()[Parameters::HASH]);
        return GuestAccountUrl::passwordReset(GuestAccountUrl::code($hash), static function (string $hash): bool {
            $status = Loader::service(Services::USER)->validateRecoverPasswordHash(urlencode($hash));
            return $status instanceof Status && $status->getError() === null;
        });
    }
}
