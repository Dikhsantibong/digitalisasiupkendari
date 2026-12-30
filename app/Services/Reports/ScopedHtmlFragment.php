<?php

namespace App\Services\Reports;

use App\Http\Controllers\Concerns\EmbedsReportLogo;
use App\Support\PrintLogo;

/**
 * Turns a standalone PDF view (a full HTML document with its own `<style>`)
 * into a fragment that can live inside a larger editable report: the `<body>`
 * content plus its CSS scoped under one class, so several such fragments —
 * each with its own `.kop`, `table`, `body` rules — coexist in one document
 * (rich-text editor and dompdf alike). `@page` rules are dropped (the report
 * sets the page), and the letterhead logos inlined as data URIs go back to
 * their `/logo/...` paths so the saved document stays small; the PDF export
 * re-inlines them ({@see EmbedsReportLogo}).
 */
class ScopedHtmlFragment
{
    /** Letterhead pictures the report PDF re-embeds from their public path. */
    private const LOGOS = ['logo/sidebar-logo.png', 'logo/logo.png', 'logo/mkp.jpg', 'logo/k3.png', 'images/laporan/pita-kop.png', 'images/har/vibration-diagram.png'];

    /** @var array<string, string>|null md5(base64 payload) => public path */
    private ?array $logoPaths = null;

    /**
     * @return array{body: string, css: string}
     */
    public function extract(string $html, string $scopeClass): array
    {
        preg_match_all('#<style[^>]*>(.*?)</style>#is', $html, $styles);
        $css = $this->scopeCss(implode("\n", $styles[1]), '.'.$scopeClass);

        $body = preg_match('#<body[^>]*>(.*)</body>#is', $html, $match) ? $match[1] : $html;
        $body = (string) preg_replace('#<(script|style)[^>]*>.*?</\1>#is', '', $body);

        return ['body' => $this->unInlineLogos(trim($body)), 'css' => $css];
    }

    /**
     * Prefix every selector with the scope; `html`/`body` become the scope itself.
     */
    public function scopeCss(string $css, string $scope): string
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        $css = (string) preg_replace('#@page[^{]*\{[^}]*\}#i', '', $css);

        $scoped = (string) preg_replace_callback('#([^{}]+)\{([^{}]*)\}#', function (array $rule) use ($scope): string {
            $selectors = array_map(function (string $selector) use ($scope): string {
                $selector = trim($selector);
                if (in_array($selector, ['html', 'body'], true)) {
                    return $scope;
                }
                if ($selector === '*') {
                    return "{$scope}, {$scope} *";
                }

                return $scope.' '.(string) preg_replace('#^(html|body)\s+#i', '', $selector);
            }, explode(',', $rule[1]));

            return implode(', ', $selectors).' {'.trim($rule[2]).'}'."\n";
        }, $css);

        // Guard against Tailwind `.grid { display: grid; }` colliding with `<table class="grid">` in host pages.
        $reset = "{$scope} table {display: table;}\n"
            ."{$scope} thead {display: table-header-group;}\n"
            ."{$scope} tbody {display: table-row-group;}\n"
            ."{$scope} tfoot {display: table-footer-group;}\n"
            ."{$scope} tr {display: table-row;}\n"
            ."{$scope} th, {$scope} td {display: table-cell;}\n";

        return $reset.$scoped;
    }

    private function unInlineLogos(string $html): string
    {
        if ($this->logoPaths === null) {
            $map = [];
            foreach (self::LOGOS as $file) {
                $fullPath = public_path($file);
                if (! is_file($fullPath)) {
                    continue;
                }
                $map[md5(base64_encode((string) file_get_contents($fullPath)))] = "/{$file}";
                if ($file === 'logo/sidebar-logo.png') {
                    $map[md5(base64_encode(PrintLogo::png($fullPath)))] = "/{$file}";
                }
            }
            $this->logoPaths = $map;
        }

        return (string) preg_replace_callback(
            '#data:image/[\w.+-]+;base64,([A-Za-z0-9+/=]+)#',
            fn (array $match): string => $this->logoPaths[md5($match[1])] ?? $match[0],
            $html,
        );
    }
}
