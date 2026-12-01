<?php

declare(strict_types=1);

namespace Plugins\ComLogicommerceMagicfront\Core\Resources;

/**
 * `page.postToc`: the subtitles of the article's text, so the table of contents (postToc) can be painted on the server
 * and the page does not jump when its script fills it. `[{level, id, text}]` in the order of the text: `level` 2 or 3
 * (h2, h3; the piece keeps the h3 or not by its depth), `id` the anchor, `text` the subtitle as the browser shows it.
 *
 * The anchors are the ones postContent@2's script gives the subtitles (and postToc@1's, which names them the same
 * way): a subtitle that has an `id` keeps it; one without, its words in lower case, without accents, joined by
 * hyphens (`section-<n>` when nothing is left, n = its place among the text's h2 and h3), with `-2`, `-3`… when the
 * name is already taken. The script looks in the whole document for a taken name, this only in the text: an element
 * outside the text with the same id would still make the script add a suffix the list does not have.
 *
 * A subtitle without text is left out of the list (the piece's script does the same) but keeps its place in the count.
 * It only reads the text: it never changes what the merchant wrote.
 *
 * @package Plugins\ComLogicommerceMagicfront\Core\Resources
 */
final class BlogPostToc {

    /**
     * The subtitles of `$html`, the article's text (`post.language.content`); [] without text or subtitles.
     *
     * @return array<int, array{level: int, id: string, text: string}>
     */
    public static function of(string $html): array {
        if (trim($html) === '' || stripos($html, '<h') === false) {
            return [];
        }
        $root = self::parse($html);
        if ($root === null) {
            return [];
        }
        $taken = [];
        foreach (self::elements($root) as $element) {
            $id = (string) $element->getAttribute('id');
            if ($id !== '') {
                $taken[$id] = true;
            }
        }
        $toc = [];
        $index = 0;
        foreach (self::elements($root) as $element) {
            $tag = strtolower((string) $element->nodeName);
            if ($tag !== 'h2' && $tag !== 'h3') {
                continue;
            }
            $text = (string) $element->textContent;
            $id = (string) $element->getAttribute('id');
            if ($id === '') {
                $base = self::slug($text);
                $base = $base !== '' ? $base : 'section-' . ($index + 1);
                $id = $base;
                for ($n = 2; isset($taken[$id]); $n++) {
                    $id = $base . '-' . $n;
                }
                $taken[$id] = true;
            }
            $index++;
            if (trim($text) !== '') {
                $toc[] = ['level' => $tag === 'h2' ? 2 : 3, 'id' => $id, 'text' => trim($text)];
            }
        }
        return $toc;
    }

    /**
     * A subtitle's anchor as the pieces' scripts name it: NFD, without the combining accents (U+0300–U+036F), lower
     * case, every run of anything but `a-z0-9` a hyphen, no hyphen at either end.
     */
    public static function slug(string $text): string {
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_D) ?: $text;
        } else {
            $text = self::withoutLatinAccents($text);
        }
        $text = preg_replace('/[\x{0300}-\x{036f}]/u', '', $text) ?? $text;
        $text = mb_strtolower($text, 'UTF-8');
        $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? $text;
        return trim($text, '-');
    }

    /** The text as a document (HTML5 parser where PHP has it, as the browser reads it); null when it cannot be read. */
    private static function parse(string $html): mixed {
        if (class_exists(\Dom\HTMLDocument::class)) {
            try {
                $document = \Dom\HTMLDocument::createFromString(
                    '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
                    \LIBXML_NOERROR
                );
                return $document->body;
            } catch (\Throwable) {
                return null;
            }
        }
        if (!class_exists(\DOMDocument::class)) {
            return null;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>');
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded ? $document->getElementsByTagName('body')->item(0) : null;
    }

    /** Every element under `$root`, in document order. */
    private static function elements(mixed $root): \Generator {
        foreach ($root->getElementsByTagName('*') as $element) {
            yield $element;
        }
    }

    /** Without intl: the accented Latin letters an article is written with, as their letter (what NFD leaves of them). */
    private static function withoutLatinAccents(string $text): string {
        return strtr($text, [
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'À' => 'A', 'Á' => 'A', 'Â' => 'A',
            'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e', 'È' => 'E', 'É' => 'E',
            'Ê' => 'E', 'Ë' => 'E', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'Ì' => 'I', 'Í' => 'I', 'Î' => 'I',
            'Ï' => 'I', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O',
            'Õ' => 'O', 'Ö' => 'O', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U',
            'Ü' => 'U', 'ý' => 'y', 'ÿ' => 'y', 'Ý' => 'Y', 'Ÿ' => 'Y', 'ñ' => 'n', 'Ñ' => 'N', 'ç' => 'c', 'Ç' => 'C',
        ]);
    }
}
