<?php

namespace Tests\Unit;

use App\Http\Controllers\Operasi\PengusahaanKwhController;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Tests\TestCase;

/**
 * Every Akses 2 menu tells whether the page must be filled in, fills itself or
 * only shows figures (user, 2026-12-30). The mark must agree with the routes: a
 * page without a save route is "lihat", a page with one never is.
 */
class MenuFillTest extends TestCase
{
    /** Pages whose save route is named other than `store`. */
    private const SAVES = ['store', 'sync'];

    public function test_every_menu_has_a_mark_that_agrees_with_its_save_route(): void
    {
        $menus = $this->menus();
        $this->assertGreaterThan(60, count($menus));

        $wrong = [];

        foreach ($menus as ['title' => $title, 'route' => $route, 'kind' => $kind]) {
            $prefix = $this->routePrefix($route);
            $saves = collect(self::SAVES)->contains(fn (string $action): bool => Router::has("{$prefix}.{$action}"));

            if (! Router::has("{$prefix}.index") || $saves === ($kind === 'lihat')) {
                $wrong[] = "{$title} ({$prefix}): {$kind}";
            }
        }

        $this->assertSame([], $wrong);
    }

    public function test_the_read_only_kwh_pages_are_marked_as_only_shown(): void
    {
        $kinds = array_column($this->menus(), 'kind', 'route');
        $pages = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => str_starts_with($route->getActionName(), PengusahaanKwhController::class)
                && str_ends_with((string) $route->getName(), '.index'));

        $this->assertNotEmpty($pages);

        foreach ($pages as $page) {
            $key = collect(array_keys($kinds))->first(fn (string $name): bool => $this->routePrefix($name).'.index' === $page->getName());

            $this->assertSame($page->getActionMethod() === 'harian' ? 'otomatis' : 'lihat', $kinds[$key] ?? null, (string) $page->getName());
        }
    }

    /**
     * The menus of resources/js/lib/pengusahaan-menus.ts; `route` is the
     * Wayfinder import path of the page ("operasi/pengusahaan/stand-kwh").
     *
     * @return list<array{title: string, route: string, kind: string}>
     */
    private function menus(): array
    {
        $source = str_replace("\r\n", "\n", (string) file_get_contents(resource_path('js/lib/pengusahaan-menus.ts')));
        preg_match_all("/^import (\w+) from '@\/routes\/([^']+)';/m", $source, $imports, PREG_SET_ORDER);
        $paths = array_column($imports, 2, 1);

        $list = explode('export const PENGUSAHAAN_MENUS', explode('const MENUS: PengusahaanMenu[] = [', $source)[1])[0];
        $menus = [];

        foreach (array_slice(explode("\n        module: '", $list), 1) as $menu) {
            $this->assertMatchesRegularExpression("/\n        title: '/", $menu);
            preg_match("/\n        title: '([^']+)'/", $menu, $title);
            preg_match("/\n            kind: '(isi|otomatis|lihat)'/", $menu, $kind);
            preg_match("/\n        href:\s+(\w+)\./", $menu, $href);

            $menus[] = ['title' => $title[1], 'route' => $paths[$href[1]], 'kind' => $kind[1] ?? 'tanpa tanda'];
        }

        return $menus;
    }

    private function routePrefix(string $path): string
    {
        return str_replace('/', '.', $path);
    }
}
