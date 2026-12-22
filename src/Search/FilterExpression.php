<?php

declare(strict_types=1);

namespace DRESearch\Search;

/**
 * Structural checks for an editor-saved Typesense `filter_by` fragment (a
 * block's "locked filter").
 *
 * Typesense gives `&&` and `||` EQUAL precedence, left-associative
 * (filter.cpp in 30.2), so a fragment with an unbalanced `)` can close the
 * group the proxy wraps it in and attach an `|| …` branch that escapes every
 * other clause — including `is_public:=true`. Parentheses must therefore
 * balance outside backtick-quoted values, backticks must pair, and the
 * fragment must not mention the visibility field at all.
 *
 * A backslash is refused anywhere (IwacSearch's rule, ported back): inside a
 * backtick-quoted value Typesense may read it as escaping the closing
 * backtick, which would move where a value ends between this scan and the
 * server — and with it which parentheses count. No DRE filter needs one.
 */
final class FilterExpression
{
    public const MAX_LENGTH = 1000;

    /** Why the fragment is unusable, or null when it is structurally safe. */
    public static function problem(string $filter): ?string
    {
        if (mb_strlen($filter) > self::MAX_LENGTH) {
            // Written out, not built from MAX_LENGTH: the editor's message is
            // translated whole.
            return 'The locked filter is longer than 1000 characters.'; // @translate
        }
        if (!mb_check_encoding($filter, 'UTF-8')) {
            return 'The locked filter is not valid UTF-8.'; // @translate
        }
        if (str_contains($filter, '\\')) {
            return 'The locked filter may not contain a backslash.'; // @translate
        }
        $depth = 0;
        $quoted = false;
        $outside = '';
        $length = strlen($filter);
        for ($i = 0; $i < $length; $i++) {
            $char = $filter[$i];
            if ($char === '`') {
                $quoted = !$quoted;
                continue;
            }
            if ($quoted) {
                continue;
            }
            $outside .= $char;
            if ($char === '(') {
                $depth++;
            } elseif ($char === ')') {
                $depth--;
                if ($depth < 0) {
                    return 'The locked filter closes a parenthesis it never opened.'; // @translate
                }
            }
        }
        if ($quoted) {
            return 'The locked filter has an unterminated backtick-quoted value.'; // @translate
        }
        if ($depth !== 0) {
            return 'The locked filter has unbalanced parentheses.'; // @translate
        }
        if (preg_match('/\bis_public\b/', $outside)) {
            return 'The locked filter may not refer to is_public; visibility is enforced by the server.'; // @translate
        }
        return null;
    }
}
