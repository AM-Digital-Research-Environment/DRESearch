<?php

declare(strict_types=1);

namespace DRESearch\Security;

/** Conservative sanitizer for editor-authored block introductions. */
final class HtmlSanitizer
{
    private const ALLOWED_TAGS = ['p', 'br', 'strong', 'em', 'b', 'i', 'ul', 'ol', 'li', 'blockquote', 'code', 'a'];
    private const DROP_WITH_CONTENTS = ['script', 'style', 'template', 'iframe', 'object', 'embed', 'svg', 'math'];

    public static function sanitize(string $html): string
    {
        $html = trim($html);
        if ($html === '') {
            return '';
        }
        $document = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        // Parsed as a whole document and read back from <body>: a wrapper
        // element of our own would be closed early by a stray end tag in the
        // pasted HTML (`</div>`), silently dropping everything after it.
        $document->loadHTML(
            '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
            LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $document->getElementsByTagName('body')->item(0);
        if ($root === null) {
            return '';
        }

        self::clean($root);
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $document->saveHTML($child);
        }
        return $out;
    }

    private static function clean(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            // Comments, processing instructions and CDATA are not content.
            if (!$child instanceof \DOMElement && !$child instanceof \DOMText || $child instanceof \DOMCdataSection) {
                $node->removeChild($child);
                continue;
            }
            if ($child instanceof \DOMElement) {
                $tag = strtolower($child->tagName);
                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    if (in_array($tag, self::DROP_WITH_CONTENTS, true)) {
                        $node->removeChild($child);
                        continue;
                    }
                    // Clean descendants before unwrapping this presentation-only
                    // container; moved nodes have already passed the same policy.
                    self::clean($child);
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    if ($tag !== 'a' || !in_array($name, ['href', 'title'], true)) {
                        $child->removeAttributeNode($attribute);
                    }
                }
                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    // A site-relative path, but not `//host` or `/\host`, which
                    // browsers resolve to another host.
                    if (!preg_match('#^https?://#i', $href) && !preg_match('#^/(?![/\x5c])#', $href)) {
                        $child->removeAttribute('href');
                    } else {
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                }
            }
            self::clean($child);
        }
    }
}
