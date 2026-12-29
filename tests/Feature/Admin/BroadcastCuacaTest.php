<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\Machine;
use App\Models\Unit;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\MessageComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Cuaca terkini in the broadcast (user, 2026-12-27): read from OpenWeather at
 * the coordinates each unit has in Administrasi → Lokasi Absensi, and never a
 * reason for a message to fail.
 */
class BroadcastCuacaTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $kolaka;

    private Unit $wuaWua;

    protected function setUp(): void
    {
        parent::setUp();

        config(['wa_broadcast.delay_seconds' => 0, 'wa_broadcast.driver' => 'log', 'wa_broadcast.weather.key' => 'kunci-uji']);
        Carbon::setTestNow(Carbon::parse('2026-12-27 14:30', 'Asia/Makassar'));
        Http::preventStrayRequests();

        $this->kolaka = $this->unit('PLTD Kolaka', -4.062, 121.608);
        $this->wuaWua = $this->unit('PLTD Wua-Wua', -3.987, 122.512);
    }

    private function unit(string $name, ?float $latitude, ?float $longitude): Unit
    {
        $unit = Unit::factory()->create(['name' => $name, 'is_active' => true, 'latitude' => $latitude, 'longitude' => $longitude]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'DAIHATSU #1', 'is_active' => true]);

        return $unit;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function answer(array $changes = []): array
    {
        return [
            'weather' => [['id' => 500, 'main' => 'Rain', 'description' => 'hujan rintik-rintik']],
            'main' => ['temp' => 28.36, 'feels_like' => 32.1, 'humidity' => 84],
            'wind' => ['speed' => 3.4, 'deg' => 310],
            'rain' => ['1h' => 1.24],
            'dt' => Carbon::parse('2026-12-27 14:20', 'Asia/Makassar')->getTimestamp(),
            'cod' => 200,
            ...$changes,
        ];
    }

    private function compose(?Unit $unit, string $body = '[[blok:cuaca]]'): string
    {
        return app(MessageComposer::class)->compose($body, new BroadcastContext(Carbon::parse('2026-12-27'), $unit, '14:00'));
    }

    public function test_each_unit_gets_the_weather_at_its_own_coordinates(): void
    {
        Http::fake(fn (HttpRequest $request) => Http::response((float) $request['lat'] === -4.062
            ? $this->answer()
            : $this->answer(['weather' => [['id' => 800, 'description' => 'langit cerah']], 'main' => ['temp' => 31], 'wind' => ['speed' => 1, 'deg' => 359], 'rain' => null])));

        $this->assertSame(<<<'TEXT'
            *Cuaca PLTD Kolaka*, pukul 14.20 Wita:
              Kondisi: Hujan ringan
              Suhu: 28,4 °C, terasa 32,1 °C
              Kelembapan: 84%
              Angin: 12 km/jam dari Barat Laut
              Curah hujan: 1,2 mm/jam
            Data cuaca © OpenWeather
            TEXT, $this->compose($this->kolaka));
        $this->assertSame(<<<'TEXT'
            *Cuaca PLTD Wua-Wua*, pukul 14.20 Wita:
              Kondisi: Cerah
              Suhu: 31,0 °C
              Kelembapan: -
              Angin: 4 km/jam dari Utara
            Data cuaca © OpenWeather
            TEXT, $this->compose($this->wuaWua));

        // One message with every unit names the source once.
        $all = $this->compose(null);
        $this->assertStringContainsString("Hujan ringan\n", $all);
        $this->assertStringContainsString("mm/jam\n\n*Cuaca PLTD Wua-Wua*", $all);
        $this->assertSame(1, substr_count($all, 'OpenWeather'));

        // All units were read together by the first message; the others came from the cache.
        Http::assertSentCount(2);
        Http::assertSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://api.openweathermap.org/data/2.5/weather?')
            && (float) $request['lat'] === -3.987 && (float) $request['lon'] === 122.512
            && $request['units'] === 'metric' && $request['appid'] === 'kunci-uji');
    }

    public function test_the_weather_is_renewed_after_ten_minutes_and_with_a_new_coordinate(): void
    {
        Http::fake(fn () => Http::response($this->answer()));

        $this->compose($this->kolaka);
        $this->travel(9)->minutes();
        $this->compose($this->kolaka);
        Http::assertSentCount(2);

        $this->travel(2)->minutes();
        $this->compose($this->kolaka);
        Http::assertSentCount(4);

        $this->kolaka->update(['latitude' => -4.1]);
        $this->compose($this->kolaka->fresh());
        Http::assertSentCount(5);
    }

    public function test_a_unit_without_coordinates_is_said_and_not_asked_for(): void
    {
        Http::fake(fn () => Http::response($this->answer(['wind' => ['speed' => 0.1, 'deg' => 90]])));
        $raha = $this->unit('PLTD Raha', null, null);

        $this->assertSame('*Cuaca PLTD Raha*: - (titik koordinat unit belum diatur)', $this->compose($raha));
        Http::assertNothingSent();

        $all = $this->compose(null);
        $this->assertStringContainsString('*Cuaca PLTD Raha*: - (titik koordinat unit belum diatur)', $all);
        // Calm air has no direction.
        $this->assertStringContainsString("Angin: 0 km/jam\n", $all);
        Http::assertSentCount(2);
    }

    public function test_a_weather_failure_never_stops_the_message(): void
    {
        Log::spy();
        Http::fake(fn () => throw new ConnectionException('cURL error 28 for https://api.openweathermap.org/data/2.5/weather?appid=kunci-uji'));

        $this->assertSame("Laporan\n*Cuaca PLTD Kolaka*: - (data belum tersedia)\nTerima kasih", $this->compose($this->kolaka, "Laporan\n[[blok:cuaca]]\nTerima kasih"));
        // The next unit does not wait again.
        $this->assertStringContainsString('data belum tersedia', $this->compose($this->wuaWua));
        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'kunci-uji'));

        // An answer without weather data is no weather either; two minutes later it is asked again.
        $this->travel(3)->minutes();
        Http::swap(new Factory);
        Http::fake(fn () => Http::response(['cod' => 200, 'main' => []]));
        $this->assertStringContainsString('data belum tersedia', $this->compose($this->kolaka));
    }

    public function test_without_a_key_nothing_is_asked_and_the_message_stays_as_it_was(): void
    {
        config(['wa_broadcast.weather.key' => null]);
        $template = BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->sole();

        $this->assertStringContainsString("[[blok:data_engine]]\n\n\n[[blok:cuaca]]\n\n\nBarakallahu", $template->body);
        $this->assertSame(
            $this->compose($this->kolaka, str_replace("\n\n\n[[blok:cuaca]]", '', $template->body)),
            $this->compose($this->kolaka, $template->body),
        );
    }

    public function test_the_hourly_schedule_sends_the_weather_of_each_unit(): void
    {
        Http::fake(fn (HttpRequest $request) => Http::response($this->answer(['main' => ['temp' => (float) $request['lat'] === -4.062 ? 25 : 30]])));
        BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->value('id'),
            'frequency' => 'per_jam', 'send_time' => '00:30', 'until_hour' => 23, 'data_day' => 'hari_ini', 'per_unit' => true,
        ])->targets()->sync([BroadcastTarget::factory()->create()->id]);

        $this->artisan('broadcast:kirim')->assertSuccessful();

        $messages = BroadcastLog::query()->pluck('message', 'unit_name');
        $this->assertStringContainsString("kW*\n\n\n*Cuaca PLTD Kolaka*, pukul 14.20 Wita:\n  Kondisi: Hujan ringan\n  Suhu: 25,0 °C", $messages['PLTD Kolaka']);
        $this->assertStringContainsString('Suhu: 30,0 °C', $messages['PLTD Wua-Wua']);
        $this->assertStringEndsWith("Data cuaca © OpenWeather\n\n\nBarakallahu Fikhum dan Terima Kasih", $messages['PLTD Kolaka']);
        Http::assertSentCount(2);
    }

    public function test_the_migration_adds_the_weather_once_and_keeps_what_the_admin_wrote(): void
    {
        $own = BroadcastTemplate::factory()->create(['body' => "*Halo* {unit}\n[[blok:data_engine]]\nSalam"]);
        $other = BroadcastTemplate::factory()->create(['body' => 'Status [[blok:status_mesin]]']);
        $has = BroadcastTemplate::factory()->create(['body' => "[[blok:cuaca]]\n[[blok:data_engine]]"]);
        $migration = require database_path('migrations/2026_12_27_100000_add_weather_to_data_engine_broadcast_templates.php');

        $migration->up();
        $migration->up();

        $this->assertSame("*Halo* {unit}\n[[blok:data_engine]]\n\n\n[[blok:cuaca]]\nSalam", $own->fresh()->body);
        $this->assertSame('Status [[blok:status_mesin]]', $other->fresh()->body);
        $this->assertSame("[[blok:cuaca]]\n[[blok:data_engine]]", $has->fresh()->body);

        $migration->down();
        $this->assertSame("*Halo* {unit}\n[[blok:data_engine]]\nSalam", $own->fresh()->body);
    }

    public function test_the_admin_page_says_how_the_weather_is_doing(): void
    {
        config(['inertia.ssr.enabled' => false]);
        $this->seedAccessControl();
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->unit('PLTD Raha', null, null);
        $status = fn (): array => $this->actingAs($admin)->get(route('admin.broadcast.index'))->assertOk()->viewData('page')['props']['weather'];

        $this->assertSame(['configured' => true, 'working' => null, 'checked_at' => null, 'error' => null, 'units_without_location' => ['PLTD Raha']], $status());

        Http::fake(['*' => Http::sequence()->push(['cod' => 401], 401)->push(['cod' => 401], 401)->whenEmpty(Http::response($this->answer()))]);
        $this->actingAs($admin)->postJson(route('admin.broadcast.preview'), ['body' => '[[blok:cuaca]]', 'unit_id' => $this->kolaka->id, 'last_hour' => true])
            ->assertOk()->assertJsonPath('message', '*Cuaca PLTD Kolaka*: - (data belum tersedia)');
        $this->assertFalse($status()['working']);
        $this->assertStringContainsString('OPENWEATHER_API_KEY', $status()['error']);

        $this->travel(3)->minutes();
        $this->compose($this->kolaka);
        $this->assertSame([true, '27/12/2026 14:33', null], [$status()['working'], $status()['checked_at'], $status()['error']]);

        config(['wa_broadcast.weather.key' => '']);
        $this->assertSame([false, null], [$status()['configured'], $status()['working']]);
    }
}
