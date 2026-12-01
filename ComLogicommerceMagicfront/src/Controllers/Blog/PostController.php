<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Controllers\Blog;

use FWK\Controllers\Blog\PostController as FWKBlogPostController;
use FWK\Core\Controllers\Controller;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\BlogControllerTrait;
use Plugins\ComLogicommerceMagicfront\Core\Controllers\Traits\MagicfrontTrait;
use SDK\Core\Resources\BatchRequests;
use SDK\Dtos\Common\Route;

/**
 * Plugin override for the blog post route (RouteType::BLOG_POST). Renders the
 * MagicFront widget blob via MagicfrontTrait and binds the real route post +
 * sidebar collections + comments onto the widget Page DTOs so the blog widgets
 * read page.post / page.blogRecentPosts / page.blogCategories / page.blogTags /
 * page.blogComments.
 *
 * @see FWKBlogPostController
 *
 * @package Plugins\ComLogicommerceMagicfront\Controllers\Blog
 */
class PostController extends FWKBlogPostController {
    use MagicfrontTrait;
    use BlogControllerTrait;

    public function __construct(Route $route) {
        parent::__construct($route);
        $this->magicfrontInit($route);
    }

    protected function setBatchData(BatchRequests $requests): void {
        parent::setBatchData($requests);
        // The post's comments (with the comments piece's page size) go in the blog batch.
        $this->addBlogBatch($requests);
    }

    protected function setData(array $additionalData = []): void {
        parent::setData($additionalData);
        $post = $this->getControllerData(Controller::CONTROLLER_ITEM);
        $this->bindBlogPage([
            'post'         => $post,
            'blogComments' => $this->getControllerData(self::BLOG_COMMENTS),
        ]);
        // Once per article page, not by a piece: the visit and the structured data.
        $this->bindBlogPostHead($post);
    }
}
