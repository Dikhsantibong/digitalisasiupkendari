<?php

namespace App\Services\Reports;

/**
 * The part of a report's CSS that can apply to one of its sections. dompdf
 * matches every selector against every document, so a section carrying the CSS
 * of the whole report spent more than a third of its render on rules of other
 * sections (measured 2026-12-21).
 *
 * Only selectors naming a class or id the section does not have are left out:
 * they cannot match, so the printed page is the same. Anything not understood
 * for certain is kept.
 */
class SectionStyles
{
    public static function for(string $css, string $html): string
    {
        $classes = self::attributeValues($html, 'class');
        $ids = self::attributeValues($html, 'id');

        if ($css === '' || $classes === null || $ids === null) {
            return $css;
        }

        $withoutComments = preg_replace('#/\*[^*]*\*+(?:[^/*][^*]*\*+)*/#', '', $css);
        if ($withoutComments === null) {
            return $css;
        }

        // Innermost `selectors { declarations }` blocks; @page and @font-face name no class and stay.
        return preg_replace_callback('/([^{}@;]+)\{([^{}]*)\}/', function (array $rule) use ($classes, $ids): string {
            $selectors = array_filter(explode(',', $rule[1]), fn (string $selector): bool => self::canMatch($selector, $classes, $ids));

            return $selectors === [] ? '' : implode(',', $selectors).'{'.$rule[2].'}';
        }, $withoutComments) ?? $css;
    }

    /**
     * @param  array<string, int>  $classes
     * @param  array<string, int>  $ids
     */
    private static function canMatch(string $selector, array $classes, array $ids): bool
    {
        // :not(.x), [src$=".png"], escaped names …
        if (strpbrk($selector, '([\\"\'') !== false) {
            return true;
        }

        preg_match_all('/([.#])([\w-]+)/', $selector, $names, PREG_SET_ORDER);

        foreach ($names as [, $type, $name]) {
            if (! isset(($type === '.' ? $classes : $ids)[$name])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every name used in the section's class (or id) attributes; null when one
     * is written without quotes and so cannot be read for certain.
     *
     * @return array<string, int>|null
     */
    private static function attributeValues(string $html, string $attribute): ?array
    {
        if (preg_match('/\s'.$attribute.'\s*=\s*[^\s"\']/i', $html) !== 0) {
            return null;
        }

        if (preg_match_all('/\s'.$attribute.'\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $html, $matches) === false) {
            return null;
        }

        return array_flip(preg_split('/\s+/', html_entity_decode(implode(' ', [...$matches[1], ...$matches[2]]), ENT_QUOTES)) ?: []);
    }
}
