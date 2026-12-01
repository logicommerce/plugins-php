<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Dtos\Content;

/**
 * The JSON of a published MagicFront blob, as stored in a page's pageContent.
 *
 * MagicFront writes each language's pageContent either as the JSON itself or compressed: `mfgz:` followed by the
 * base64 of the gzipped JSON (backend `mfb.publish.compressContent`, 30-11-2026). For LogiCommerce both are plain text;
 * only this plugin reads them. Compressed, the account page goes from megabytes to a fraction, which LogiCommerce
 * accepts; in plain JSON it answered 502 and left the row without its languages.
 *
 * Every reader of a pageContent goes through here: PageDocument, ChromeDocument and BreadcrumbResolver.
 */
final class PublishedBlob {

    public const COMPRESSED_PREFIX = 'mfgz:';

    private function __construct() {
    }

    /**
     * The blob's JSON: a plain pageContent as it is, a compressed one decoded. Null when there is none or when a
     * compressed one cannot be read, so the caller treats it as a page without a MagicFront blob.
     */
    public static function json(?string $pageContent): ?string {
        if ($pageContent === null || !str_starts_with($pageContent, self::COMPRESSED_PREFIX)) {
            return $pageContent;
        }
        $gzipped = base64_decode(substr($pageContent, strlen(self::COMPRESSED_PREFIX)), true);
        if ($gzipped === false) {
            return null;
        }
        // gzdecode warns on bytes that are not gzip; a broken blob is a page without MagicFront content, not a notice.
        $json = @gzdecode($gzipped);
        return $json === false ? null : $json;
    }
}
