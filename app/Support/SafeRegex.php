<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * preg_replace / preg_replace_callback for large report HTML that never wipes
 * the document: PCRE returns null on a backtrack / JIT-stack limit (seen on the
 * production server with a 12 MB saved report), and `(string) null` silently
 * turned the whole report into one blank PDF page (user, 2026-12-08). On failure
 * the subject is returned unchanged and the error is logged.
 */
class SafeRegex
{
    /**
     * @param  string|list<string>  $pattern
     * @param  string|list<string>  $replacement
     */
    public static function replace(string|array $pattern, string|array $replacement, string $subject, int $limit = -1): string
    {
        $result = preg_replace($pattern, $replacement, $subject, $limit);

        return $result ?? self::failed($pattern, $subject);
    }

    /**
     * @param  callable(array<int|string, string>): string  $callback
     */
    public static function replaceCallback(string $pattern, callable $callback, string $subject, int $limit = -1): string
    {
        $result = preg_replace_callback($pattern, $callback, $subject, $limit);

        return $result ?? self::failed($pattern, $subject);
    }

    /**
     * @param  string|list<string>  $pattern
     */
    private static function failed(string|array $pattern, string $subject): string
    {
        Log::warning('Regex replace failed on report HTML; content kept unchanged.', [
            'error' => preg_last_error_msg(),
            'pattern' => is_array($pattern) ? implode(' | ', $pattern) : $pattern,
            'subject_bytes' => strlen($subject),
        ]);

        return $subject;
    }
}
