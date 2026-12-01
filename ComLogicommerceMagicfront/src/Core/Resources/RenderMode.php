<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * The render scenario a storefront request belongs to. Single source of truth: derived from the
 * raw signals in {@see MagicfrontUtils} plus {@see MagicfrontToken}, never re-tested elsewhere.
 *
 * Three scenarios exist — a real visitor (neither is true), the standalone preview tab (preview
 * only) and THE editor canvas (both). The pair is deliberately asymmetric: the canvas is the only
 * place mock data may appear, while preview additionally covers "not a real customer, so serve
 * the freshest unpublished content and skip the caches".
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
class RenderMode {

    /**
     * THE editor canvas: rendered for the canvas AND carrying a token.
     *
     * The token comes from {@see MagicfrontToken::getToken()} (of the cookie and the URL, the later expiry)
     * because the canvas drops the URL param on internal navigation while the cookie survives. It
     * only proves an editor session was opened, never that it is valid — the backend is what
     * rejects a bad one — so it narrows the scenario, it does not authorise it.
     */
    public static function isCanvasMode(): bool {
        return (MagicfrontUtils::isIframeRequest() || MagicfrontUtils::isCanvasFetch()) && MagicfrontToken::getToken() !== null
            && !self::isSheetPreview();
    }

    /**
     * The canvas OR the standalone preview tab (`?mfToken=…` in a top-level window), with a usable token: a frame or a
     * link without one, or with a made-up or expired one, is the store.
     *
     * Only the URL param counts here: inside the canvas the iframe half of the OR is already true,
     * and a lingering cookie must not turn a plain storefront tab into a preview.
     */
    public static function isPreviewMode(): bool {
        return (MagicfrontUtils::isIframeRequest() || MagicfrontToken::queryToken() !== null) && MagicfrontToken::getToken() !== null;
    }

    /** The URL param that asks for a sheet of the editor's canvas view ({@see isSheetMode()}). */
    public const SHEET_PARAM = 'mfSheet';

    /**
     * A SHEET of the editor's canvas view (`/canvas`): the page drawn whole, at desktop width, as one of many frames on a
     * board. It is the canvas (iframe + token) asked for with `mfSheet=1`. There the page is as tall as its content and
     * tells the editor its height, and `vh` counts against a desktop screen instead of the frame
     * (themes/default/mffJs/sheet-mode.js.twig).
     */
    public static function isSheetMode(): bool {
        return (self::isCanvasMode() || self::isSheetPreview())
            && RequestQuery::value(self::SHEET_PARAM, RequestQuery::exact()) === '1';
    }

    /** The URL flag of the preview (`mff_preview=1`), the same one the standalone preview tab carries. */
    public const PREVIEW_PARAM = 'mff_preview';

    /**
     * A sheet of the canvas view played as the customer sees it (the editor's play button: `mfSheet=1` and
     * `mff_preview=1` in an iframe with the URL token). It is NOT the editor canvas: no canvas script, no editor-only
     * notices, no sample data — the page as the standalone preview tab paints it, inside the sheet. It still runs the sheet
     * script ({@see isSheetMode()}), which says when the page is ready and keeps the browser from zooming the editor.
     */
    public static function isSheetPreview(): bool {
        return MagicfrontUtils::isIframeRequest()
            && MagicfrontToken::queryToken() !== null
            && RequestQuery::value(self::SHEET_PARAM, RequestQuery::exact()) === '1'
            && RequestQuery::value(self::PREVIEW_PARAM, RequestQuery::exact()) === '1';
    }
}
