<?php

namespace Tests\Feature\Admin;

use App\Enums\MachineStatus;
use App\Enums\RoleName;
use App\Models\BroadcastLog;
use App\Models\BroadcastSchedule;
use App\Models\BroadcastTarget;
use App\Models\BroadcastTemplate;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\BroadcastDispatcher;
use App\Services\Broadcast\EngineCard;
use App\Services\Broadcast\EngineCardImage;
use App\Services\Broadcast\MessageComposer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Infografis Data Engine (user, 2026-12-28): at 06, 11, 14, 18 and 19 the text
 * of every hour is followed by a picture of each unit, drawn by the application.
 */
class BroadcastInfografisTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private Unit $kolaka;

    private Unit $wuaWua;

    private Machine $first;

    private Machine $second;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'wa_broadcast.delay_seconds' => 0,
            'wa_broadcast.driver' => 'fonnte',
            'wa_broadcast.fonnte.token' => 'token-utama',
            'wa_broadcast.fonnte.backup_token' => null,
        ]);
        $this->at('2026-12-28 14:30');

        $this->kolaka = Unit::factory()->create(['name' => 'PLTD Kolaka', 'is_active' => true]);
        $this->wuaWua = Unit::factory()->create(['name' => 'PLTD Wua-Wua', 'is_active' => true]);
        $this->first = Machine::factory()->create(['unit_id' => $this->kolaka->id, 'name' => 'DAIHATSU #2', 'is_active' => true, 'capacity_kw' => 0.52, 'daya_mampu_netto_kw' => 0.4]);
        $this->second = Machine::factory()->create(['unit_id' => $this->kolaka->id, 'name' => 'DAIHATSU #10', 'is_active' => true, 'capacity_kw' => 1000, 'daya_mampu_netto_kw' => 850]);
        Machine::factory()->create(['unit_id' => $this->wuaWua->id, 'name' => 'MAK #1', 'is_active' => true]);

        $sheet = OperatorLogsheet::factory()->create([
            'unit_id' => $this->kolaka->id, 'engine_id' => $this->first->id, 'log_date' => '2026-12-28', 'machine_status' => MachineStatus::Ops, 'slot_statuses' => ['01:00' => 'OPS'],
        ]);
        foreach (['LOAD' => 300, 'KVAR' => 120.5, 'COS_PHI' => 0.95] as $code => $value) {
            $sheet->readings()->create(['time_slot' => '14:00', 'parameter_id' => LogsheetParameter::factory()->create(['code' => $code])->id, 'value' => $value]);
        }
        OperatorLogsheet::factory()->create([
            'unit_id' => $this->kolaka->id, 'engine_id' => $this->second->id, 'log_date' => '2026-12-28', 'machine_status' => MachineStatus::Fo, 'slot_statuses' => ['01:00' => 'FO'], 'machine_status_note' => 'Kebocoran pipa injector',
        ]);
    }

    private function at(string $time): void
    {
        Carbon::setTestNow(Carbon::parse($time, 'Asia/Makassar'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function schedule(array $attributes = []): BroadcastSchedule
    {
        $schedule = BroadcastSchedule::factory()->create([
            'broadcast_template_id' => BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->value('id'),
            'frequency' => 'per_jam', 'send_time' => '00:30', 'until_hour' => 23, 'data_day' => 'hari_ini', 'per_unit' => true, 'image_hours' => BroadcastSchedule::IMAGE_HOURS,
            ...$attributes,
        ]);
        $schedule->targets()->sync([BroadcastTarget::factory()->create(['name' => 'C tech'])->id]);

        return $schedule;
    }

    private function fonnte(string $imageReason = ''): void
    {
        Http::fake(['api.fonnte.com/send' => fn (Request $request) => $request->isMultipart() && $imageReason !== ''
            ? Http::response(['status' => false, 'reason' => $imageReason])
            : Http::response(['status' => true, 'id' => ['1']])]);
    }

    /** @return list<array{0: string|null, 1: bool, 2: string}> unit, picture, status of each message in order */
    private function messages(): array
    {
        return array_values(BroadcastLog::query()->orderBy('id')->get()->map(fn (BroadcastLog $log): array => [$log->unit_name, $log->card !== null, $log->status->value])->all());
    }

    private function admin(): User
    {
        $this->seedAccessControl();

        return $this->userWithRole(RoleName::SuperAdmin);
    }

    /** @return array{0: int, 1: int} width and height */
    private function pictureSize(string $png): array
    {
        $size = getimagesizefromstring($png);
        $this->assertIsArray($size);
        $this->assertSame(IMAGETYPE_PNG, $size[2]);

        return [$size[0], $size[1]];
    }

    public function test_the_picture_follows_the_texts_at_the_hours_the_user_asked_for(): void
    {
        $this->fonnte();
        $this->schedule();

        $withPicture = [];
        foreach (range(0, 23) as $hour) {
            BroadcastLog::query()->delete();
            $this->at(sprintf('2026-12-28 %02d:30', $hour));
            app(BroadcastDispatcher::class)->queueDue(Carbon::now('Asia/Makassar'));
            $this->assertSame(2, BroadcastLog::query()->whereNull('card')->count(), "teks pukul {$hour}");
            if (BroadcastLog::query()->whereNotNull('card')->count() === 2) {
                $withPicture[] = $hour;
            }
        }
        $this->assertSame([6, 11, 14, 18, 19], $withPicture);
    }

    public function test_the_picture_is_uploaded_with_a_short_text(): void
    {
        $this->fonnte();
        $this->schedule();

        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->artisan('broadcast:kirim')->assertSuccessful();

        // All texts first, then the pictures; once.
        $this->assertSame([['PLTD Kolaka', false, 'sent'], ['PLTD Wua-Wua', false, 'sent'], ['PLTD Kolaka', true, 'sent'], ['PLTD Wua-Wua', true, 'sent']], $this->messages());
        Http::assertSentCount(4);

        /** @var list<Request> $requests */
        $requests = Http::recorded()->map(fn (array $pair): Request => $pair[0])->values()->all();
        $this->assertSame([false, false, true, true], array_map(fn (Request $request): bool => $request->isMultipart(), $requests));
        $this->assertStringContainsString('Laporan Data Engine PLN Nusantara Power', $requests[0]['message']);

        // Fonnte can only read an upload with the boundary in its header.
        $this->assertStringStartsWith('multipart/form-data; boundary=', $requests[2]->header('Content-Type')[0]);
        $parts = collect($requests[2]->data())->keyBy('name');
        $this->assertSame(['target', 'message', 'countryCode', 'connectOnly', 'file'], $parts->keys()->sortBy(fn (string $name): int => (int) array_search($name, ['target', 'message', 'countryCode', 'connectOnly', 'file'], true))->values()->all());
        $this->assertSame(implode("\n", [
            '*PLTD Kolaka*, 28 Desember 2026 pukul 14.00 Wita',
            'Total beban 300 kW, cadangan daya 100 kW, HOP -',
            'Mesin operasi 1 dari 2',
            'Gangguan (FO): DAIHATSU #10',
        ]), $parts['message']['contents']);
        $this->assertSame(1080, $this->pictureSize($parts['file']['contents'])[0]);
    }

    public function test_the_picture_holds_the_figures_of_the_text(): void
    {
        $card = app(EngineCard::class)->of($this->kolaka, Carbon::parse('2026-12-28'), '14:00');

        $this->assertSame(['DAIHATSU #2', 'DAIHATSU #10'], array_column($card['machines'], 'name'));
        $this->assertSame([300.0, 120.5, 0.95, 400.0, 'OPS', null], [$card['machines'][0]['load'], $card['machines'][0]['kvar'], $card['machines'][0]['cos_phi'], $card['machines'][0]['dmp_kw'], $card['machines'][0]['status'], $card['machines'][0]['note']]);
        // Not in the Logsheet = not known, never 0.
        $this->assertSame([null, null, 'FO', 'Kebocoran pipa injector'], [$card['machines'][1]['load'], $card['machines'][1]['kvar'], $card['machines'][1]['status'], $card['machines'][1]['note']]);
        $this->assertSame([300.0, 100.0, null, null], [$card['total_load'], $card['reserve'], $card['hop'], $card['weather']]);

        $text = app(MessageComposer::class)->compose('[[blok:data_engine]]', new BroadcastContext(Carbon::parse('2026-12-28'), $this->kolaka, '14:00'));
        $this->assertStringContainsString("Total Beban: 300,00 kW\nCadangan Daya: 100,00 kW", $text);
    }

    public function test_a_refused_picture_leaves_the_text_sent_and_goes_to_the_manual_list(): void
    {
        $this->fonnte('file format not supported');
        $admin = $this->admin();
        $this->schedule(['unit_ids' => [$this->kolaka->id]]);

        $this->artisan('broadcast:kirim')->assertSuccessful();

        $this->assertSame([['PLTD Kolaka', false, 'sent'], ['PLTD Kolaka', true, 'manual']], $this->messages());
        $this->assertStringContainsString('file format not supported', (string) BroadcastLog::query()->latest('id')->value('error'));
        $this->assertStringContainsString('Salin pesan atau unduh gambar untuk C tech', (string) json_encode($admin->notifications()->sole()->data));
    }

    public function test_a_picture_that_cannot_be_made_never_stops_a_text(): void
    {
        $this->fonnte();
        $this->schedule();
        $this->mock(EngineCardImage::class)->shouldReceive('png')->andThrow(new RuntimeException('GD'));

        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame([['PLTD Kolaka', false, 'sent'], ['PLTD Wua-Wua', false, 'sent'], ['PLTD Kolaka', true, 'manual'], ['PLTD Wua-Wua', true, 'manual']], $this->messages());
        Http::assertSentCount(2);

        // Its data cannot be read: only the texts are written.
        BroadcastLog::query()->delete();
        $this->at('2026-12-28 18:30');
        $this->mock(EngineCard::class)->shouldReceive('of')->andThrow(new RuntimeException('data'));
        $this->artisan('broadcast:kirim')->assertSuccessful();
        $this->assertSame([['PLTD Kolaka', false, 'sent'], ['PLTD Wua-Wua', false, 'sent']], $this->messages());
    }

    public function test_kirim_sekarang_brings_the_picture_at_any_hour(): void
    {
        $this->fonnte();
        $admin = $this->admin();
        $this->at('2026-12-28 15:05');
        $schedule = $this->schedule(['unit_ids' => [$this->kolaka->id]]);

        $this->actingAs($admin)->post(route('admin.broadcast.schedules.run', $schedule))->assertRedirect();
        $this->assertSame([['PLTD Kolaka', false, 'sent'], ['PLTD Kolaka', true, 'sent']], $this->messages());

        // Without image hours: the text only, as before.
        BroadcastLog::query()->delete();
        $schedule->update(['image_hours' => null]);
        $this->at('2026-12-28 15:06');
        $this->actingAs($admin)->post(route('admin.broadcast.schedules.run', $schedule))->assertRedirect();
        $this->assertSame([['PLTD Kolaka', false, 'sent']], $this->messages());
    }

    public function test_only_a_data_engine_schedule_per_unit_sends_pictures(): void
    {
        $schedule = $this->schedule(['image_hours' => [0, 14]]);

        $this->assertSame([true, true, false, false], [$schedule->sendsImage('14:00'), $schedule->sendsImage('24:00'), $schedule->sendsImage('15:00'), $schedule->sendsImage(null, true)]);
        $this->assertTrue($schedule->sendsImage('15:00', true));

        $schedule->per_unit = false;
        $this->assertFalse($schedule->sendsImage('14:00'));
        $schedule->per_unit = true;
        $schedule->template->update(['body' => 'Selamat pagi']);
        $this->assertFalse($schedule->sendsImage('14:00', true));
    }

    public function test_the_admin_sees_saves_and_previews_the_picture(): void
    {
        $this->fonnte();
        $admin = $this->admin();
        $this->schedule(['unit_ids' => [$this->kolaka->id]]);
        $this->artisan('broadcast:kirim')->assertSuccessful();
        [$text, $picture] = BroadcastLog::query()->orderBy('id')->get()->all();

        $this->actingAs($admin)->get(route('admin.broadcast.index'))->assertInertia(fn ($page) => $page
            ->where('schedules.0.image_hours', [6, 11, 14, 18, 19])
            ->where('default_image_hours', [6, 11, 14, 18, 19])
            ->where('logs.0.has_image', true)
            ->where('logs.1.has_image', false)
            ->missing('logs.0.card'));

        $shown = $this->actingAs($admin)->get(route('admin.broadcast.logs.image', $picture))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame(1080, $this->pictureSize((string) $shown->getContent())[0]);
        $this->actingAs($admin)->get(route('admin.broadcast.logs.image', [$picture, 'unduh' => 1]))
            ->assertHeader('Content-Disposition', 'attachment; filename="data-engine-pltd-kolaka-2026-12-28-1400.png"');
        $this->actingAs($admin)->get(route('admin.broadcast.logs.image', $text))->assertNotFound();

        $sample = $this->actingAs($admin)->get(route('admin.broadcast.sample-image', ['unit_id' => $this->kolaka->id]))->assertOk();
        $this->pictureSize((string) $sample->getContent());
        $this->actingAs($admin)->getJson(route('admin.broadcast.sample-image', ['unit_id' => 0]))->assertUnprocessable();

        // The same picture later, whatever changed in the Logsheet since.
        OperatorLogsheet::query()->delete();
        $this->assertSame($shown->getContent(), $this->actingAs($admin)->get(route('admin.broadcast.logs.image', $picture))->getContent());

        $operator = $this->userWithRole(RoleName::Operator, $this->kolaka);
        $this->actingAs($operator)->get(route('admin.broadcast.logs.image', $picture))->assertForbidden();
        $this->actingAs($operator)->get(route('admin.broadcast.sample-image', ['unit_id' => $this->kolaka->id]))->assertForbidden();
    }

    public function test_the_admin_chooses_the_hours(): void
    {
        $admin = $this->admin();
        $payload = [
            'name' => 'Data engine', 'broadcast_template_id' => BroadcastTemplate::query()->where('name', 'Laporan Data Engine per Jam')->value('id'), 'frequency' => 'per_jam', 'send_time' => '00:30',
            'until_hour' => 23, 'days' => [], 'data_day' => 'hari_ini', 'per_unit' => true, 'unit_ids' => [], 'image_hours' => [19, 6, 6, 11], 'target_ids' => [BroadcastTarget::factory()->create()->id], 'is_active' => true,
        ];

        $this->actingAs($admin)->post(route('admin.broadcast.schedules.store'), [...$payload, 'image_hours' => [24]])->assertSessionHasErrors('image_hours.0');
        $this->actingAs($admin)->post(route('admin.broadcast.schedules.store'), $payload)->assertSessionHasNoErrors();
        $schedule = BroadcastSchedule::query()->sole();
        $this->assertSame([6, 11, 19], $schedule->image_hours);

        foreach ([['image_hours' => []], ['per_unit' => false], ['frequency' => 'harian']] as $change) {
            $this->actingAs($admin)->put(route('admin.broadcast.schedules.update', $schedule), [...$payload, ...$change])->assertSessionHasNoErrors();
            $this->assertNull($schedule->fresh()->image_hours);
        }
    }

    public function test_schedules_that_exist_get_the_hours_of_the_user(): void
    {
        $data = $this->schedule(['image_hours' => null]);
        $oneMessage = $this->schedule(['image_hours' => null, 'per_unit' => false]);
        $other = BroadcastSchedule::factory()->create(['broadcast_template_id' => BroadcastTemplate::factory()->create(['body' => 'Selamat pagi'])->id, 'frequency' => 'per_jam', 'per_unit' => true]);

        $migration = require database_path('migrations/2026_12_28_100000_add_images_to_broadcast_tables.php');
        $migration->down();
        $migration->up();

        $this->assertSame([[6, 11, 14, 18, 19], null, null], [$data->fresh()->image_hours, $oneMessage->fresh()->image_hours, $other->fresh()->image_hours]);
    }

    /** User (2026-12-28): a corporate look with the PLN Nusantara Power logo, in the colours of the report covers. */
    public function test_the_picture_has_the_letterhead_with_the_logo(): void
    {
        $picture = imagecreatefromstring(app(EngineCardImage::class)->png(app(EngineCard::class)->of($this->kolaka, Carbon::parse('2026-12-28'), '14:00')));
        $this->assertNotFalse($picture);
        $color = fn (int $x, int $y): string => sprintf('%06X', imagecolorat($picture, $x, $y) & 0xFFFFFF);

        // The yellow field of the logo starts at the margin: its transparent edge is cut off.
        [$red, $green, $blue] = array_map(hexdec(...), str_split($color(62, 42), 2));
        $this->assertTrue($red > 240 && $green > 225 && $blue < 60, $color(62, 42));
        $this->assertSame(['FFFFFF', '05A4E3', 'FDF200', 'E21E26', '0B3B54'], [$color(20, 20), $color(100, 143), $color(850, 143), $color(1030, 143), $color(20, 200)]);
    }

    public function test_it_draws_every_kind_of_unit(): void
    {
        $image = app(EngineCardImage::class);
        $machine = ['name' => 'CUMMINS #1', 'capacity' => null, 'dmn' => null, 'dmp' => 1.0, 'dmp_kw' => 1000.0, 'load' => 1100.0, 'kvar' => 10.0, 'cos_phi' => 0.9, 'status' => 'OPS', 'note' => null];
        $card = [
            'unit' => 'PLTD Poasia Containerized', 'date' => '2026-12-28', 'slot' => '24:00', 'hop' => null, 'machines' => [], 'total_load' => 0, 'reserve' => null, 'weather' => null,
        ];
        $empty = $this->pictureSize($image->png($card));

        // Every status, an unknown DMP, a long note with an emoji and letters outside the typeface.
        $machines = [$machine, [...$machine, 'dmp' => null, 'dmp_kw' => null], [...$machine, 'load' => 0, 'note' => str_repeat('Menunggu suku cadang ± 3 hari Ω 🔧 ', 9)]];
        foreach ([...array_column(MachineStatus::cases(), 'value'), null] as $status) {
            $machines[] = [...$machine, 'load' => null, 'kvar' => null, 'cos_phi' => null, 'status' => $status];
        }
        $full = $this->pictureSize($image->png([...$card, 'machines' => $machines]));
        $this->assertSame([1080, 1080], [$empty[0], $full[0]]);
        $this->assertGreaterThan($empty[1], $full[1]);

        $weather = ['condition' => 'Cerah', 'temperature' => 28.4, 'feels_like' => null, 'humidity' => null, 'wind_kmh' => null, 'wind_from' => null, 'rain_mm' => null, 'observed_at' => Carbon::now()->getTimestamp()];
        foreach (['Cerah', 'Cerah berawan', 'Berawan tebal', 'Hujan ringan', 'Hujan petir', 'Kabut'] as $condition) {
            $this->assertSame($empty[1] + 200, $this->pictureSize($image->png([...$card, 'weather' => [...$weather, 'condition' => $condition]]))[1]);
        }
    }
}
