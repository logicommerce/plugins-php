<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers;

use FWK\Core\Resources\Loader;
use FWK\Core\Resources\Response;
use FWK\Enums\Parameters;
use FWK\Enums\Services;
use Plugins\ComLogicommerceMagicfront\Controllers\Resources\Internal\PluginRoute\ComLogicommerceMagicfrontController;
use Plugins\ComLogicommerceMagicfront\Core\Resources\BlogLinks;
use Plugins\ComLogicommerceMagicfront\Core\Resources\WidgetLocator;
use Plugins\ComLogicommerceMagicfront\Core\Services\BlogPageBinder;
use Plugins\ComLogicommerceMagicfront\Dtos\Common\PluginProperties;
use Plugins\ComLogicommerceMagicfront\Enums\SpecialPagePId;
use SDK\Core\Dtos\ElementCollection;
use SDK\Dtos\Blog\BlogPost;
use SDK\Services\Parameters\Groups\Blog\BlogPostCommentsParametersGroup;

/**
 * «Ver más comentarios» (E31, #5937; contract §2.6): `type=mffBlogComments&id=<post>&page=N` answers the HTML of that
 * page of the post's comments, painted by the same comments piece of the published post page (`mff_BLOG_POST`), so the
 * piece swaps its list without reloading. A `?commentsPage` on the post's own address would not reach PHP (Varnish
 * keeps only the store's parameters), and this route is never cached: what loads here is never an hour old.
 *
 * `widgetId` names the comments piece when the page has more than one; without it, the first one. The page size is
 * the piece's (`perPage`).
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Controllers\Handlers
 */
class BlogCommentsHandler extends WidgetContentHandler {

    /** The comments piece. */
    public const FAMILY = 'postComments';

    public function supports(string $type): bool {
        return $type === BlogLinks::TYPE_COMMENTS;
    }

    public function getRawResponseContent(ComLogicommerceMagicfrontController $controller): ?string {
        Response::addHeader('Cache-Control: no-store, private');
        $postId   = (int) ($controller->getRequestParamValue(Parameters::ID, false) ?? 0);
        $page     = max(1, (int) ($controller->getRequestParamValue(Parameters::PAGE, false) ?? 1));
        $widgetId = (string) ($controller->getRequestParamValue(Parameters::WIDGET_ID, false) ?? '');
        if ($postId <= 0) {
            return '';
        }
        try {
            $document = PluginProperties::loadPageDocument(SpecialPagePId::BLOG_POST);
            if ($document === null) {
                return '';
            }
            $pages  = $document->toPages();
            $widget = $widgetId !== '' ? WidgetLocator::findById($pages, $widgetId) : WidgetLocator::findByType($pages, self::FAMILY);
            if ($widget === null || $widget->getCustomType() !== self::FAMILY) {
                return '';
            }
            $blog = Loader::service(Services::BLOG);
            $post = $blog->getBlogPost($postId);
            if (!$post instanceof BlogPost || $post->getError() !== null) {
                return '';
            }
            $params = new BlogPostCommentsParametersGroup();
            $params->setPage($page);
            $perPage = BlogLinks::commentsPerPage($widget->getModuleSettings() ?? []);
            if ($perPage !== null) {
                $params->setPerPage($perPage);
            }
            $session = $controller->getControllerSession();
            $subtree = [];
            $this->collectSubtree($widget, $subtree);
            (new BlogPageBinder([
                'post'            => $post,
                'blogComments'    => $blog->getBlogPostComments($postId, $params),
                'blogSettings'    => Loader::service(Services::SETTINGS)->getBlogSettings(),
                'userLogged'      => $session !== null && $session->isLogged(),
                'blogPostActions' => BlogLinks::postActions($postId),
            ]))->applyTo(new ElementCollection(['items' => [$widget]]));
            $types = [];
            foreach ($subtree as $node) {
                if ((string) $node->getCustomType() !== '') {
                    $types[$node->getTemplateKey()] = true;
                }
            }
            $widgetTemplateList = $this->buildWidgetTemplateList(array_keys($types), $document->templatesById());
            return $this->renderWidget($controller, $widget, $widgetTemplateList);
        } catch (\Throwable $e) {
            return '';
        }
    }
}
