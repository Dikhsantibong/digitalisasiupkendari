<?php

namespace App\Services\Notifications;

/**
 * The text of a notification with its codes filled in: "{unit}" becomes the
 * name of the unit. A part in square brackets that holds a code disappears when
 * that code has no value: "[ di {lokasi}]". Brackets without a code ("[PENTING]")
 * and codes the notification does not know stay as they were typed.
 */
class NotificationText
{
    private const CODE = '/\{([a-z_]+)\}/';

    /**
     * @param  array<string, string|int|float|null>  $values
     */
    public static function render(string $template, array $values): string
    {
        $text = (string) preg_replace_callback('/\[([^\[\]]*)\]/u', function (array $part) use ($values): string {
            $codes = array_intersect(self::codes($part[1]), array_keys($values));

            if ($codes === []) {
                return $part[0];
            }

            return array_filter($codes, fn (string $code): bool => blank($values[$code])) === [] ? $part[1] : '';
        }, $template);

        return trim((string) preg_replace_callback(
            self::CODE,
            fn (array $code): string => array_key_exists($code[1], $values) ? (string) $values[$code[1]] : $code[0],
            $text,
        ));
    }

    /**
     * The codes used in a text, without their braces.
     *
     * @return list<string>
     */
    public static function codes(string $template): array
    {
        preg_match_all(self::CODE, $template, $found);

        return array_values(array_unique($found[1]));
    }
}
