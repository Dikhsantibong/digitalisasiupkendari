<?php

namespace Tests\Feature;

use App\Enums\RoleName;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\ErrorPage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

class ErrorPageTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAccessControl();
    }

    /** @return array<string, string> */
    private function inertiaHeaders(): array
    {
        return [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
        ];
    }

    public function test_inertia_and_browser_requests_render_error_page_for_handled_http_statuses(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/_test/err-401', fn () => abort(401));
            Route::get('/_test/err-403', fn () => abort(403));
            Route::get('/_test/err-405-target', fn () => 'ok');
            Route::post('/_test/err-405-only-post', fn () => 'ok');
            Route::get('/_test/err-429', function (): void {
                throw new ThrottleRequestsException('Too Many Attempts.', null, ['Retry-After' => '45']);
            });
            Route::get('/_test/err-503', function (): void {
                throw new HttpException(503, 'Service Unavailable', null, ['Retry-After' => '120']);
            });
            Route::get('/_test/err-500', function (): void {
                throw new RuntimeException('SQLSTATE[HY000] internal database error');
            });
        });

        $cases = [
            ['uri' => '/_test/err-401', 'status' => 401, 'title' => 'Autentikasi Diperlukan'],
            ['uri' => '/_test/err-403', 'status' => 403, 'title' => 'Anda Tidak Memiliki Akses'],
            ['uri' => '/halaman-yang-tidak-ada-sama-sekali', 'status' => 404, 'title' => 'Halaman Tidak Ditemukan'],
            ['uri' => '/_test/err-405-only-post', 'status' => 405, 'title' => 'Permintaan Tidak Didukung'],
            ['uri' => '/_test/err-429', 'status' => 429, 'title' => 'Terlalu Banyak Permintaan'],
            ['uri' => '/_test/err-503', 'status' => 503, 'title' => 'Layanan Sedang Tidak Tersedia'],
        ];

        foreach ($cases as $case) {
            $this->get($case['uri'])
                ->assertStatus($case['status'])
                ->assertInertia(fn (Assert $page) => $page
                    ->component('error')
                    ->where('status', $case['status'])
                    ->where('title', $case['title'])
                    ->where('detail', null));

            $this->get($case['uri'], $this->inertiaHeaders())
                ->assertStatus($case['status'])
                ->assertHeader('X-Inertia', 'true')
                ->assertJsonPath('component', 'error')
                ->assertJsonPath('props.status', $case['status'])
                ->assertJsonPath('props.title', $case['title'])
                ->assertJsonPath('props.detail', null);
        }

        // Retry-After header is preserved on 429 and 503 responses.
        $this->get('/_test/err-429', $this->inertiaHeaders())
            ->assertStatus(429)
            ->assertHeader('Retry-After', '45');

        $this->get('/_test/err-503', $this->inertiaHeaders())
            ->assertStatus(503)
            ->assertHeader('Retry-After', '120');

        // 500 error renders the Indonesian error page without leaking internal messages when app.debug is false.
        config()->set('app.debug', false);
        $this->get('/_test/err-500')
            ->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page
                ->component('error')
                ->where('status', 500)
                ->where('title', 'Terjadi Kesalahan pada Server')
                ->where('detail', null));

        $this->get('/_test/err-500', $this->inertiaHeaders())
            ->assertStatus(500)
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 500)
            ->assertJsonPath('props.title', 'Terjadi Kesalahan pada Server')
            ->assertJsonPath('props.detail', null);
    }

    public function test_custom_403_message_is_exposed_while_default_laravel_and_500_messages_are_hidden(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::get('/_test/err-403-custom', fn () => abort(403, 'Akun Anda tidak diizinkan mengubah laporan final.'));
            Route::get('/_test/err-403-authz', function (): void {
                throw new AuthorizationException('This action is unauthorized.');
            });
        });

        $this->get('/_test/err-403-custom', $this->inertiaHeaders())
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 403)
            ->assertJsonPath('props.detail', 'Akun Anda tidak diizinkan mengubah laporan final.');

        $this->get('/_test/err-403-authz', $this->inertiaHeaders())
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 403)
            ->assertJsonPath('props.detail', null);

        // Read-only user hitting a write endpoint keeps its custom Indonesian 403 detail.
        $managerUp = $this->userWithRole(RoleName::ManagerUp);
        $this->actingAs($managerUp)
            ->post(route('announcements.dismiss'), [], $this->inertiaHeaders())
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.status', 403)
            ->assertJsonPath('props.detail', 'Akun ini hanya dapat melihat dan mengunduh data — tidak dapat menyimpan, mengubah, atau menghapus.')
            ->assertJsonPath('props.home_url', route('portal.index'))
            ->assertJsonPath('props.home_label', 'Ke Portal Pemantauan');
    }

    public function test_500_is_not_overridden_when_app_debug_is_true(): void
    {
        Route::middleware('web')->get('/_test/err-500-debug', function (): void {
            throw new RuntimeException('Debug stacktrace exception');
        });

        config()->set('app.debug', true);

        $response = $this->get('/_test/err-500-debug');
        $response->assertStatus(500);
        $this->assertFalse($response->headers->has('X-Inertia'));
        $this->assertStringNotContainsString('"component":"error"', (string) $response->getContent());
    }

    public function test_json_requests_keep_json_error_responses(): void
    {
        Route::middleware('web')->get('/_test/err-403-json', fn () => abort(403, 'Akses ditolak'));

        $this->getJson('/_test/err-403-json')
            ->assertForbidden()
            ->assertJson(['message' => 'Akses ditolak']);

        $this->getJson('/tidak-ditemukan-json-route')
            ->assertNotFound()
            ->assertJsonStructure(['message']);
    }

    public function test_signed_in_user_gets_dashboard_home_link_on_error_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('admin.roles.index'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('error')
                ->where('signed_in', true)
                ->where('home_url', route('dashboard'))
                ->where('home_label', 'Ke Dashboard'));

        $this->actingAs($user)
            ->get(route('admin.roles.index'), $this->inertiaHeaders())
            ->assertForbidden()
            ->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', 'error')
            ->assertJsonPath('props.signed_in', true)
            ->assertJsonPath('props.home_url', route('dashboard'))
            ->assertJsonPath('props.home_label', 'Ke Dashboard');
    }

    public function test_all_blade_fallback_error_views_render_cleanly(): void
    {
        foreach ([401, 403, 404, 405, 419, 429, 500, 503] as $status) {
            $definition = ErrorPage::definition($status);
            $html = view("errors.{$status}")->render();

            $this->assertStringContainsString('KIT-SIPP', $html);
            $this->assertStringContainsString("HTTP {$status}", $html);
            $this->assertStringContainsString($definition['title'], $html);
        }
    }
}
