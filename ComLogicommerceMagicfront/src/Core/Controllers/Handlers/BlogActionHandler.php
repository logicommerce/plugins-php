<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers;

use Plugins\ComLogicommerceMagicfront\Core\Theme\CaptchaRule;
use FWK\Core\FilterInput\FilterInputFactory;
use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Response;
use FWK\Core\Resources\Utils;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogLinks;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogVotes;
use Plugins\ComLogicommerceMagicfront\Core\Resources\CaptchaPlugin;
use Plugins\ComLogicommerceMagicfront\Core\Resources\RequestQuery;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use Plugins\ComLogicommerceMagicfront\Enums\WidgetFamily;
use SDK\Core\Dtos\PluginProperties;
use SDK\Core\Resources\Cookie;
use SDK\Dtos\Blog\BlogPost;
use SDK\Dtos\Settings\BlogSettings;
use SDK\Enums\BlogPostCommentMode;
use SDK\Services\Parameters\Groups\Blog\AddBlogPostCommentParametersGroup;

/**
 * The post's actions (E31, #5937; contract §2.6), on the plugin's route, never cached: rate (`mffBlogRate`), like
 * (`mffBlogLike`), dislike (`mffBlogDislike`), count a visit (`mffBlogHit`) and comment or answer (`mffBlogComment`).
 *
 * - They act only by POST and from the store's own pages (`Origin` or `Referer` of the store): a form or a script
 *   elsewhere cannot vote nor comment for a visitor. A GET to rate, like or dislike votes nothing: it answers the
 *   post's totals and the visitor's state, which the cached page cannot carry (rule 7).
 * - One vote per post and visitor ({@see BlogVotes}); no captcha on a one-click action.
 * - Commenting checks what the store's own comment route checks (`AddCommentController`): who may comment
 *   (`commentsMode` and the session) and the captcha when the store has a captcha plugin ({@see CaptchaPlugin}).
 *
 * Every answer is JSON: `{success, error?, rating, rates, likes, dislikes, liked, disliked, rated}` for the votes,
 * `{success, error?}` for a visit or a comment. The errors are codes (`METHOD`, `ORIGIN`, `POST`, `RATING`, `CLOSED`,
 * `LOGIN_REQUIRED`, `CAPTCHA`, `INVALID`, `API`): the pieces say them in their own words, in the store's language.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers
 */
class BlogActionHandler extends AbstractPluginRouteHandler {

    private const VOTES = [
        BlogLinks::TYPE_RATE    => BlogVotes::RATE,
        BlogLinks::TYPE_LIKE    => BlogVotes::LIKE,
        BlogLinks::TYPE_DISLIKE => BlogVotes::DISLIKE,
    ];

    /** A comment the API is sent: the fields of the store's own form. */
    private const MAX_NICK = 100;

    private const MAX_EMAIL = 254;

    public function supports(string $type): bool {
        return isset(self::VOTES[$type]) || $type === BlogLinks::TYPE_HIT || $type === BlogLinks::TYPE_COMMENT;
    }

    public function isRawResponse(): bool {
        return true;
    }

    public function getRawResponseContentType(): ?string {
        return 'application/json; charset=' . \CHARSET;
    }

    public function getRawResponseContent(ComLogicommerceMagicfrontController $controller): ?string {
        Response::addHeader('Cache-Control: no-store, private');
        $type   = (string) ($controller->getRequestParamValue(Parameters::TYPE, false) ?? '');
        $postId = (int) ($controller->getRequestParamValue(Parameters::ID, false) ?? 0);
        try {
            return json_encode($this->answer($controller, $type, $postId), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (\Throwable $e) {
            return json_encode(['success' => false, 'error' => 'API']);
        }
    }

    private function answer(ComLogicommerceMagicfrontController $controller, string $type, int $postId): array {
        if ($postId <= 0) {
            return ['success' => false, 'error' => 'POST'];
        }
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        if (isset(self::VOTES[$type]) && !$post) {
            return ['success' => true] + $this->totals($postId);
        }
        if (!$post) {
            return ['success' => false, 'error' => 'METHOD'];
        }
        if (!BlogVotes::sameOrigin($_SERVER['HTTP_ORIGIN'] ?? null, $_SERVER['HTTP_REFERER'] ?? null, (string) ($_SERVER['HTTP_HOST'] ?? ''))) {
            return ['success' => false, 'error' => 'ORIGIN'];
        }
        $body = self::body();
        return match ($type) {
            BlogLinks::TYPE_HIT     => $this->hit($postId),
            BlogLinks::TYPE_COMMENT => $this->comment($controller, $postId, $body),
            default                 => $this->vote($postId, self::VOTES[$type], $body),
        };
    }

    private function vote(int $postId, string $action, array $body): array {
        $rating = null;
        if ($action === BlogVotes::RATE) {
            $rating = BlogVotes::rating($body[Parameters::RATING] ?? null);
            if ($rating === null) {
                return ['success' => false, 'error' => 'RATING'];
            }
        }
        $result = BlogVotes::apply(BlogVotes::parse(Cookie::get(BlogVotes::COOKIE)), $postId, $action);
        $blog   = Loader::service(Services::BLOG);
        foreach ($result['calls'] as $call) {
            $status = $call === BlogVotes::CALL_RATE ? $blog->postRate($postId, (int) $rating) : $blog->$call($postId);
            if (self::failed($status)) {
                return ['success' => false, 'error' => 'API'] + $this->totals($postId);
            }
        }
        Cookie::set(BlogVotes::COOKIE, BlogVotes::serialize($result['state']));
        return ['success' => true] + $this->totals($postId, $result['state']);
    }

    private function hit(int $postId): array {
        return self::failed(Loader::service(Services::BLOG)->postDoneHit($postId))
            ? ['success' => false, 'error' => 'API']
            : ['success' => true];
    }

    private function comment(ComLogicommerceMagicfrontController $controller, int $postId, array $body): array {
        $settings = Loader::service(Services::SETTINGS)->getBlogSettings();
        $mode     = $settings instanceof BlogSettings ? (string) $settings->getCommentsMode() : '';
        $session  = $controller->getControllerSession();
        if ($mode === BlogPostCommentMode::ONLY_REGISTERED_USERS && !($session !== null && $session->isLogged())) {
            return ['success' => false, 'error' => 'LOGIN_REQUIRED'];
        }
        if ($mode !== BlogPostCommentMode::ANONYMOUS_AND_REGISTERED_USERS && $mode !== BlogPostCommentMode::ONLY_REGISTERED_USERS) {
            return ['success' => false, 'error' => 'CLOSED'];
        }
        $captcha = CaptchaPlugin::store()->properties();
        // The comment form's own «captcha» setting decides, never the theme: read from the article page, where the form
        // lives, whatever the browser posts or sends as Referer (CaptchaRule::widgetAsksOn).
        if ($captcha !== null && CaptchaRule::widgetAsksOn(SpecialPagePId::BLOG_POST, WidgetFamily::POST_COMMENT_FORM) && !self::captchaValid($body[Parameters::CAPTCHA_TOKEN] ?? null, $captcha)) {
            return ['success' => false, 'error' => 'CAPTCHA'];
        }
        $text  = trim((string) ($body[Parameters::COMMENT] ?? ''));
        $nick  = trim((string) ($body[Parameters::NICK] ?? ''));
        $email = trim((string) ($body[Parameters::EMAIL] ?? ''));
        $reply = (int) ($body['commentId'] ?? 0);
        if ($text === '' || $nick === '' || mb_strlen($nick) > self::MAX_NICK
            || ($email !== '' && (mb_strlen($email) > self::MAX_EMAIL || filter_var($email, FILTER_VALIDATE_EMAIL) === false))) {
            return ['success' => false, 'error' => 'INVALID'];
        }
        $params = new AddBlogPostCommentParametersGroup();
        $params->setComment($text);
        $params->setNick($nick);
        if ($email !== '') {
            $params->setEmail($email);
        }
        if ($reply > 0) {
            $params->setCommentId($reply);
        }
        return self::failed(Loader::service(Services::BLOG)->postAddComment($postId, $params))
            ? ['success' => false, 'error' => 'API']
            : ['success' => true];
    }

    /** The post's totals, read again, and the visitor's state. */
    private function totals(int $postId, ?array $state = null): array {
        $post = Loader::service(Services::BLOG)->getBlogPost($postId);
        $totals = $post instanceof BlogPost && !self::failed($post)
            ? ['rating' => $post->getRating(), 'rates' => $post->getRates(), 'likes' => $post->getLikes(), 'dislikes' => $post->getDislikes()]
            : [];
        return $totals + BlogVotes::of($state ?? BlogVotes::parse(Cookie::get(BlogVotes::COOKIE)), $postId);
    }

    /**
     * The posted fields this handler reads, each through its filter ({@see RequestQuery::posted()}): the `data` object
     * the store's own forms send, the fields of a form or a JSON body. The comment and the nick go through the FWK's
     * filters for the store's own comment form (`FilterInputFactory::getAddCommentUserParameters`); the rating, the
     * email and the answered comment are only cleaned, so the checks below still tell the visitor what was wrong.
     */
    private static function body(): array {
        $fwk = FilterInputFactory::getAddCommentUserParameters();
        return RequestQuery::posted([
            Parameters::COMMENT       => $fwk[Parameters::COMMENT],
            Parameters::NICK          => $fwk[Parameters::NICK],
            Parameters::EMAIL         => RequestQuery::text(),
            Parameters::RATING        => RequestQuery::text(),
            Parameters::CAPTCHA_TOKEN => RequestQuery::exact(),
            'commentId'               => RequestQuery::text(),
        ]);
    }

    private static function failed(mixed $response): bool {
        if ($response === null) {
            return true;
        }
        return is_object($response) && method_exists($response, 'getError') && $response->getError() !== null;
    }

    /** The captcha plugin's own check, as the store's forms do (`FWK\Core\Controllers\Traits\CheckCaptcha`). */
    private static function captchaValid(mixed $token, PluginProperties $properties): bool {
        if (!is_string($token) || $token === '') {
            return false;
        }
        try {
            $validator  = 'Plugins\\' . Utils::getCamelFromSnake($properties->getPluginModule(), '.') . '\\Core\\Resources\\TokenValidator';
            return class_exists($validator) && $validator::verifyToken($token, $properties, 'submit');
        } catch (\Throwable) {
            return false;
        }
    }
}
