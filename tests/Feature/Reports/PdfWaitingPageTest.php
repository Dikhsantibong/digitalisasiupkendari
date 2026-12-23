<?php

namespace Tests\Feature\Reports;

use App\Http\Middleware\ShowPdfWaitingPage;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A PDF opened in a tab first shows the waiting page; everything else about the
 * address stays as it was (user, 2026-12-23).
 */
class PdfWaitingPageTest extends TestCase
{
    private const TAB = ['Sec-Fetch-Dest' => 'document'];

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('uji/pdf', fn () => response(request()->fullUrl().'|'.implode(',', array_keys(request()->query())), 200, ['Content-Type' => 'application/pdf']));
        Route::get('uji/daftar', fn () => 'daftar');
    }

    public function test_a_tab_gets_the_waiting_page_and_then_the_pdf_itself(): void
    {
        $waiting = $this->get('/uji/pdf?unit_id=3&bulan=2026-12', self::TAB)
            ->assertOk()
            ->assertViewIs('reports.pdf-loading')
            ->assertSee('Menyiapkan PDF')
            ->assertHeaderMissing('Set-Cookie');

        $this->assertStringContainsString('no-store', (string) $waiting->headers->get('Cache-Control'));

        $url = $waiting->viewData('url');
        $this->assertStringStartsWith('/uji/pdf?unit_id=3&bulan=2026-12&'.ShowPdfWaitingPage::READY.'=', $url);

        // The page asks for the PDF as a tab again: no second waiting page, and the PDF sees its own address.
        $pdf = $this->get($url, self::TAB)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertSee('/uji/pdf?', false);

        $this->assertStringNotContainsString(ShowPdfWaitingPage::READY, (string) $pdf->getContent());
        $this->assertStringEndsWith('|unit_id,bulan', (string) $pdf->getContent());

        // The mark by which a page left behind by a download knows its file was sent.
        [$name, $token] = explode('=', $waiting->viewData('sentCookie'));
        $this->assertSame($token, $pdf->getCookie($name, decrypt: false)?->getValue());
        $this->assertFalse($pdf->getCookie($name, decrypt: false)->isHttpOnly());
    }

    public function test_a_signed_address_and_an_empty_parameter_survive_the_detour(): void
    {
        Route::get('uji-tanda/pdf', fn () => response(request()->hasValidSignature() ? 'sah' : 'rusak', 200, ['Content-Type' => 'application/pdf']))->name('uji.tanda');
        Route::getRoutes()->refreshNameLookups();
        $signed = URL::signedRoute('uji.tanda', ['nama' => 'PLTD Uji & Coba', 'kosong' => '']);

        $url = $this->get($signed, self::TAB)->assertOk()->viewData('url');

        $this->assertStringContainsString('kosong=', $url);
        $this->get($url, self::TAB)->assertOk()->assertSee('sah');
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function straightRequests(): array
    {
        return [
            'preview iframe' => ['/uji/pdf', ['Sec-Fetch-Dest' => 'iframe']],
            'fetch' => ['/uji/pdf', ['Sec-Fetch-Dest' => 'empty']],
            'browser without Sec-Fetch' => ['/uji/pdf', []],
            'download' => ['/uji/pdf?download=1', self::TAB],
            'any other page' => ['/uji/daftar', self::TAB],
        ];
    }

    /**
     * @param  array<string, string>  $headers
     */
    #[DataProvider('straightRequests')]
    public function test_other_requests_go_straight_on(string $url, array $headers): void
    {
        $content = (string) $this->get($url, $headers)->assertOk()->getContent();

        $this->assertStringNotContainsString('Menyiapkan PDF', $content);
        $this->assertStringNotContainsString(ShowPdfWaitingPage::READY, $content);
    }

    public function test_the_waiting_page_never_opens_what_the_account_may_not_see(): void
    {
        $url = $this->get('/operator/opname-bbm/pdf?tanggal=2026-12-20', self::TAB)->assertOk()->viewData('url');

        $this->get($url, self::TAB)->assertRedirect(route('login'));
    }

    public function test_a_tab_opened_before_its_address_is_known_shows_the_same_sheets(): void
    {
        $this->get(route('pdf.loading'))->assertOk()->assertSee('Menyiapkan PDF')->assertViewHas('url', null);
    }
}
