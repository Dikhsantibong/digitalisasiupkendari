<?php

namespace Tests\Feature\Admin;

use App\Enums\BotMessageStatus;
use App\Enums\MachineStatus;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\BotMessage;
use App\Models\Employee;
use App\Models\LogsheetParameter;
use App\Models\Machine;
use App\Models\OperatorLogsheet;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\Bot\BotCommand;
use App\Services\Broadcast\Bot\BotCommandParser;
use App\Services\Broadcast\Bot\BotNumbers;
use App\Services\Broadcast\Bot\BotReport;
use App\Services\Broadcast\Bot\BotReportPdf;
use App\Services\Broadcast\Bot\BotRunner;
use App\Services\MaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Bot WhatsApp tahap 1 (user, 2026-12-28): commands without AI, in a private
 * chat, from numbers registered in the application, within the rights of the
 * account.
 */
class BotWhatsappTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PHONE = '6281200000001';

    private Unit $poasia;

    private Unit $kolaka;

    private User $operator;

    private int $inbox = 100;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'wa_broadcast.bot.enabled' => true,
            'wa_broadcast.driver' => 'fonnte',
            'wa_broadcast.fonnte.token' => 'token-utama',
            'wa_broadcast.fonnte.backup_token' => null,
            // The pages must not ask a running Vite for their HTML.
            'inertia.ssr.enabled' => false,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-28 14:30', 'Asia/Makassar'));
        Http::preventStrayRequests();
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => true, 'id' => ['1']])]);

        $this->seedAccessControl();
        $ulPoasia = ServiceUnit::factory()->create(['name' => 'UL PLTD Poasia']);
        $ulKolaka = ServiceUnit::factory()->create(['name' => 'UL PLTD Kolaka']);
        $this->poasia = $this->unit('PLTD Poasia', $ulPoasia);
        $this->unit('PLTD Poasia Containerized', $ulPoasia);
        $this->kolaka = $this->unit('PLTD Kolaka', $ulKolaka);
        $this->unit('PLTG Kolaka', $ulKolaka);

        $this->operator = $this->userWithRole(RoleName::KoordinatorOperasi, $this->poasia);
        $this->operator->update(['phone' => '0812-0000-0001']);
    }

    private function unit(string $name, ServiceUnit $ul): Unit
    {
        $unit = Unit::factory()->create(['name' => $name, 'service_unit_id' => $ul->id, 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MESIN #1', 'is_active' => true, 'capacity_kw' => 1000, 'daya_mampu_netto_kw' => 800]);

        return $unit;
    }

    /**
     * @param  array<string, mixed>  $more
     */
    private function chat(string $text, string $sender = self::PHONE, array $more = []): TestResponse
    {
        return $this->postJson(route('whatsapp.webhook', BotRunner::secret()), [
            'device' => '6281100000000', 'sender' => $sender, 'message' => $text, 'inboxid' => (string) $this->inbox++, 'timestamp' => 1, ...$more,
        ]);
    }

    /** @return list<string> the texts sent to WhatsApp, in order */
    private function answers(): array
    {
        return Http::recorded()->map(fn (array $pair): string => $this->field($pair[0], 'message'))->values()->all();
    }

    private function field(Request $request, string $name): string
    {
        return $request->isMultipart()
            ? (string) collect($request->data())->firstWhere('name', $name)['contents']
            : (string) $request[$name];
    }

    private function fakeReport(?string $pdf): MockInterface
    {
        return $this->mock(BotReportPdf::class)->shouldReceive('of')->andReturn($pdf)->getMock();
    }

    public function test_a_registered_number_gets_the_data_of_its_unit(): void
    {
        $sheet = OperatorLogsheet::factory()->create([
            'unit_id' => $this->poasia->id, 'engine_id' => $this->poasia->machines()->value('id'), 'log_date' => '2026-12-28', 'machine_status' => MachineStatus::Ops, 'slot_statuses' => ['01:00' => 'OPS'],
        ]);
        $sheet->readings()->create(['time_slot' => '14:00', 'parameter_id' => LogsheetParameter::factory()->create(['code' => 'LOAD'])->id, 'value' => 512]);

        $this->chat('Data Poasia')->assertOk();

        $this->assertCount(1, $this->answers());
        $text = $this->answers()[0];
        $this->assertStringContainsString("*Data Engine*\nSenin, 28 Desember 2026, pukul 14.00 Wita", $text);
        $this->assertStringContainsString('PLTD Poasia', $text);
        $this->assertStringContainsString('Beban: 512 kW', $text);
        $this->assertStringEndsWith('_Bot KIT-SIPP_', $text);
        Http::assertSent(fn (Request $request): bool => $request['target'] === self::PHONE && $request->hasHeader('Authorization', 'token-utama'));

        $message = BotMessage::query()->sole();
        $this->assertSame(BotMessageStatus::Answered, $message->status);
        $this->assertTrue($message->user->is($this->operator));
    }

    public function test_the_hour_can_be_named(): void
    {
        $this->chat('data poasia jam 9');
        $this->chat('data poasia jam 20');
        $this->chat('data poasia kemarin');

        $this->assertStringContainsString('Senin, 28 Desember 2026, pukul 09.00 Wita', $this->answers()[0]);
        // 20.00 of today has not come yet: the last one was yesterday.
        $this->assertStringContainsString('Minggu, 27 Desember 2026, pukul 20.00 Wita', $this->answers()[1]);
        $this->assertStringContainsString('Minggu, 27 Desember 2026, pukul 24.00 Wita', $this->answers()[2]);
    }

    public function test_an_account_of_a_closed_unit_is_told_that_its_access_is_not_open(): void
    {
        $this->poasia->update(['is_active' => false]);

        $this->chat('data poasia');
        app(BotRunner::class)->run();
        // Told once a day, not for every message.
        $this->chat('data poasia lagi');
        app(BotRunner::class)->run();

        $this->assertCount(1, $this->answers());
        $this->assertStringContainsString('*Akses unit Anda belum dibuka*', $this->answers()[0]);
        $this->assertSame(['Akses unit akun ini belum dibuka.'], BotMessage::query()->pluck('error')->unique()->values()->all());
    }

    public function test_another_unit_is_refused_and_a_shared_name_is_asked_back(): void
    {
        $this->chat('data pltd kolaka');
        $this->assertStringContainsString('tidak memiliki akses ke data ini untuk PLTD Kolaka', $this->answers()[0]);

        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $admin->update(['phone' => '+62 812 0000 0002']);
        $this->chat('data kolaka', '6281200000002');

        $this->assertStringContainsString('*Unit yang mana?*', $this->answers()[1]);
        $this->assertStringContainsString("- data pltd kolaka\n- data pltg kolaka", $this->answers()[1]);
    }

    public function test_an_account_without_the_logsheet_right_gets_no_data(): void
    {
        $k3 = $this->userWithRole(RoleName::KoordinatorK3, $this->poasia);
        $k3->update(['phone' => '081200000003']);
        $this->assertFalse($k3->hasPermissionTo(PermissionName::OperatorLogsheetView));

        foreach (['data poasia', 'status mesin', 'logsheet'] as $text) {
            $this->chat($text, '6281200000003');
        }

        foreach ($this->answers() as $answer) {
            $this->assertStringContainsString('*Tidak dapat dibuka*', $answer);
        }
        $this->assertCount(3, $this->answers());

        $this->chat('menu', '6281200000003');
        $this->assertStringNotContainsString('*data ', $this->answers()[3]);
        $this->assertStringContainsString('*laporan k3 poasia desember*', $this->answers()[3]);
    }

    public function test_status_and_logsheet(): void
    {
        OperatorLogsheet::factory()->create([
            'unit_id' => $this->poasia->id, 'engine_id' => $this->poasia->machines()->value('id'), 'log_date' => '2026-12-28', 'machine_status' => MachineStatus::Fo, 'slot_statuses' => ['01:00' => 'FO'], 'machine_status_note' => 'Kebocoran pipa injector',
        ]);
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $admin->update(['phone' => '6281200000002']);

        $this->chat('status mesin', '6281200000002');
        $this->assertStringContainsString('- PLTD Poasia: 0 dari 1 operasi. Gangguan (FO): MESIN #1', $this->answers()[0]);
        $this->assertStringContainsString('- PLTG Kolaka: 0 dari 1 operasi', $this->answers()[0]);

        $this->chat('status poasia', '6281200000002');
        $this->assertStringContainsString('- MESIN #1: FO, Kebocoran pipa injector', $this->answers()[1]);
        $this->assertStringContainsString('Operasi 0 dari 1 mesin', $this->answers()[1]);

        $this->chat('siapa yang belum isi logsheet', '6281200000002');
        $this->assertStringContainsString("*Logsheet belum lengkap*\nSenin, 28 Desember 2026, sampai pukul 14.30 Wita", $this->answers()[2]);
        $this->assertStringContainsString('- PLTD Kolaka: MESIN #1 (', $this->answers()[2]);
        $this->assertStringNotContainsString('- PLTD Poasia:', $this->answers()[2]);
        $this->assertStringContainsString('Sudah lengkap: 1 unit', $this->answers()[2]);
    }

    public function test_the_weather_is_only_offered_when_it_is_set_up(): void
    {
        config(['wa_broadcast.weather.key' => null]);
        $this->chat('cuaca poasia');
        $this->assertStringContainsString('Data cuaca belum diaktifkan', $this->answers()[0]);
        $this->chat('menu');
        $this->assertStringNotContainsString('cuaca', $this->answers()[1]);
    }

    public function test_ordinary_chats_are_neither_answered_nor_stored(): void
    {
        foreach ([
            'Assalamualaikum pak',
            'laporan k3 sudah saya kirim ya pak, mohon dicek',
            'data poasia sudah masuk semua belum ya',
            'status anak saya sudah sembuh',
            'bantuan dana desa sudah cair',
            "menu\nbaris kedua",
            'besok rapat jam 8',
            '',
        ] as $text) {
            $this->chat($text)->assertOk();
        }

        Http::assertNothingSent();
        $this->assertSame(0, BotMessage::query()->count());
    }

    public function test_group_chats_and_unreadable_posts_are_ignored(): void
    {
        $this->chat('menu', '120363000000000000@g.us', ['member' => self::PHONE])->assertOk();
        $this->chat('menu', self::PHONE, ['member' => self::PHONE])->assertOk();
        $this->chat('menu', '')->assertOk();
        $this->postJson(route('whatsapp.webhook', BotRunner::secret()), ['message' => ['menu'], 'sender' => ['x']])->assertOk();
        $this->post(route('whatsapp.webhook', BotRunner::secret()))->assertOk();

        Http::assertNothingSent();
        $this->assertSame(0, BotMessage::query()->count());
    }

    public function test_the_same_chat_delivered_again_is_answered_once(): void
    {
        $this->chat('menu', more: ['inboxid' => '77']);
        $this->chat('menu', more: ['inboxid' => '77']);

        Http::assertSentCount(1);
        $this->assertSame(1, BotMessage::query()->count());
    }

    public function test_the_address_needs_its_secret_and_no_session(): void
    {
        $this->postJson('/webhook/whatsapp/'.str_repeat('a', 40), ['sender' => self::PHONE, 'message' => 'menu'])->assertNotFound();
        $this->assertSame(0, BotMessage::query()->count());

        $response = $this->chat('menu')->assertOk();
        $this->assertSame([], $response->headers->getCookies());

        // Switched off: accepted, so Fonnte does not repeat it, and nothing happens.
        config(['wa_broadcast.bot.enabled' => false]);
        $this->chat('menu')->assertOk();
        Http::assertSentCount(1);
    }

    public function test_an_unregistered_number_is_told_once_a_day_and_gets_nothing(): void
    {
        $this->chat('data poasia', '6281299999999');
        $this->chat('laporan operasi poasia', '6281299999999');

        $this->assertCount(1, $this->answers());
        $this->assertStringContainsString('*Nomor belum terdaftar*', $this->answers()[0]);
        $this->assertSame([BotMessageStatus::Refused, BotMessageStatus::Refused], BotMessage::query()->pluck('status')->all());
    }

    public function test_an_inactive_account_and_a_number_of_two_accounts_get_nothing(): void
    {
        $this->operator->update(['is_active' => false]);
        $this->chat('data poasia');
        $this->assertStringContainsString('*Nomor belum terdaftar*', $this->answers()[0]);

        foreach ([1, 2] as $_) {
            $this->userWithRole(RoleName::KoordinatorOperasi, $this->poasia)->update(['phone' => '081200000005']);
        }
        $this->chat('data poasia', '6281200000005');
        $this->assertStringContainsString('*Nomor ini dipakai beberapa akun*', $this->answers()[1]);
        $this->assertNull(BotMessage::query()->latest('id')->first()->user_id);
    }

    /** A Manager UL edits Data Pegawai and its account: that number must not open the account. */
    public function test_the_number_in_data_pegawai_opens_nothing(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        Employee::factory()->create(['user_id' => $admin->id, 'unit_id' => $this->poasia->id, 'phone' => '+62 812-0000-0007', 'is_active' => true]);

        $this->chat('data poasia', '6281200000007');

        $this->assertNull(BotMessage::query()->sole()->user_id);
        $this->assertStringContainsString('*Nomor belum terdaftar*', $this->answers()[0]);
    }

    public function test_an_account_without_a_unit_is_told_so(): void
    {
        User::factory()->create(['phone' => '6281200000009', 'is_active' => true]);
        foreach (['menu', 'data poasia', 'data poasai', 'laporan operasi', 'laporan operasi poasia november'] as $text) {
            $this->chat($text, '6281200000009');
        }

        $this->assertStringContainsString('belum ditugaskan pada unit mana pun', $this->answers()[0]);
        foreach (array_slice($this->answers(), 1) as $answer) {
            $this->assertStringContainsString('tidak memiliki akses', $answer);
        }
    }

    public function test_too_many_commands_are_not_answered(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->chat('menu')->assertOk();
        }

        Http::assertSentCount(20);
    }

    public function test_nothing_is_shown_during_maintenance(): void
    {
        $this->mock(MaintenanceMode::class)->shouldReceive('isEnabled')->andReturnTrue();
        $this->chat('data poasia');

        $this->assertStringContainsString('*KIT-SIPP sedang dalam pemeliharaan*', $this->answers()[0]);
        $this->assertStringNotContainsString('Beban', $this->answers()[0]);
    }

    public function test_a_report_is_sent_as_a_pdf(): void
    {
        $this->fakeReport('%PDF-1.7 isi');
        $this->chat('laporan operasi poasia november');

        $this->assertCount(2, $this->answers());
        $this->assertStringContainsString("*Laporan Project Operasi*\nPLTD Poasia, November 2026", $this->answers()[0]);
        $this->assertStringContainsString('Sedang disiapkan', $this->answers()[0]);

        /** @var Request $upload */
        $upload = Http::recorded()->last()[0];
        $file = collect($upload->data())->firstWhere('name', 'file');
        $this->assertSame('%PDF-1.7 isi', $file['contents']);
        $this->assertSame('Laporan-Project-Operasi-PLTD-Poasia-November-2026.pdf', $file['filename']);
        $this->assertSame('Laporan-Project-Operasi-PLTD-Poasia-November-2026.pdf', $this->field($upload, 'filename'));
        $this->assertStringContainsString('unit_id='.$this->poasia->id.'&month=11&year=2026', $this->answers()[1]);
        $this->assertSame('Laporan-Project-Operasi-PLTD-Poasia-November-2026.pdf', BotMessage::query()->sole()->document);
    }

    public function test_the_report_per_bidang_is_one_for_the_ul(): void
    {
        $this->fakeReport('%PDF-1.7 isi');
        $tl = $this->userWithRole(RoleName::TeamLeaderK3, $this->kolaka);
        $tl->update(['phone' => '6281200000008']);
        $this->assertTrue($tl->hasPermissionTo(PermissionName::K3PengusahaanView));

        // PLTD and PLTG Kolaka are of the same UL: no question back.
        $this->chat('laporan k3 kolaka 11/2026', '6281200000008');
        $this->assertStringContainsString("*Laporan K3 & Keamanan*\nUL PLTD Kolaka, November 2026", $this->answers()[0]);
        foreach ($this->answers() as $answer) {
            $this->assertStringNotContainsStringIgnoringCase('pengusahaan', preg_replace('#https?://\S+#', '', $answer));
        }
        $this->assertSame('Laporan-K3-Keamanan-UL-PLTD-Kolaka-November-2026.pdf', BotMessage::query()->sole()->document);
    }

    public function test_a_report_outside_the_rights_or_the_calendar_is_not_made(): void
    {
        $this->mock(BotReportPdf::class)->shouldNotReceive('of');

        $this->chat('laporan operasi pltd kolaka november');
        $this->assertStringContainsString('tidak memiliki akses ke laporan ini untuk PLTD Kolaka', $this->answers()[0]);
        $this->chat('laporan k3 poasia november');
        $this->assertStringContainsString('tidak memiliki akses ke laporan ini untuk PLTD Poasia', $this->answers()[1]);
        $this->chat('laporan operasi poasia november 2027');
        $this->assertStringContainsString('Periode November 2027 belum berjalan', $this->answers()[2]);
        $this->chat('laporan poasia november');
        $this->assertStringContainsString('Sebutkan bidangnya: operasi', $this->answers()[3]);
        // A shared name of units that are all closed is refused, not asked back.
        $this->chat('laporan operasi kolaka november');
        $this->assertStringContainsString('tidak memiliki akses ke data ini untuk PLTD Kolaka dan PLTG Kolaka', $this->answers()[4]);
    }

    public function test_a_report_that_cannot_be_sent_gives_the_address_instead(): void
    {
        config(['wa_broadcast.bot.max_file_mb' => 1]);
        $this->fakeReport('%PDF-'.str_repeat('x', 1024 * 1024 + 10));
        $this->chat('laporan operasi poasia november');

        Http::assertNotSent(fn (Request $request): bool => $request->isMultipart());
        $this->assertStringContainsString('melebihi batas kirim 1 MB', $this->answers()[1]);
        $this->assertStringContainsString(route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', 'unit_id' => $this->poasia->id, 'month' => 11, 'year' => 2026]), $this->answers()[1]);
        $this->assertSame(BotMessageStatus::Answered, BotMessage::query()->sole()->status);
    }

    public function test_a_failure_is_told_and_recorded(): void
    {
        $this->mock(BotReportPdf::class)->shouldReceive('of')->andThrow(new \RuntimeException('rusak'));
        $this->chat('laporan operasi poasia november')->assertOk();

        $this->assertStringContainsString('*Jawaban gagal disusun*', $this->answers()[1]);
        $this->assertSame(BotMessageStatus::Failed, BotMessage::query()->sole()->status);
    }

    public function test_the_pdf_is_made_with_the_rights_of_the_account(): void
    {
        $url = fn (Unit $unit): string => route('operasi.laporan.document.pdf', ['report' => 'laporan-operasi-bulanan', 'unit_id' => $unit->id, 'month' => 11, 'year' => 2026]);
        $report = fn (Unit $unit): BotReport => new BotReport('Laporan', $unit->name, 'November 2026', $url($unit));
        $reports = app(BotReportPdf::class);
        $outer = app('request');

        // Even asked directly, the route itself refuses a unit of somebody else.
        $this->assertNull($reports->of($this->operator, $report($this->kolaka)));
        $this->assertStringStartsWith('%PDF-', (string) $reports->of($this->operator, $report($this->poasia)));

        $this->assertNull(Auth::user());
        $this->assertSame($outer, app('request'));
        $this->assertDatabaseCount('sessions', 0);
    }

    public function test_no_answer_can_start_the_bot_again(): void
    {
        $this->fakeReport('%PDF-1.7 isi');
        foreach (['menu', 'data poasia', 'data poasai', 'status mesin', 'logsheet', 'cuaca poasia', 'laporan', 'laporan operasi poasia november'] as $text) {
            $this->chat($text);
        }

        $parser = app(BotCommandParser::class);
        foreach ($this->answers() as $answer) {
            $this->assertNull($parser->parse($answer), $answer);
        }
    }

    public function test_old_commands_are_given_up_and_deleted(): void
    {
        $late = BotMessage::factory()->create(['user_id' => $this->operator->id, 'created_at' => now()->subHour()]);
        $old = BotMessage::factory()->create(['created_at' => now()->subDays(91), 'status' => BotMessageStatus::Answered]);
        $this->artisan('bot:jawab')->assertSuccessful();

        $this->assertSame(BotMessageStatus::Failed, $late->fresh()->status);
        $this->assertNull($old->fresh());
        Http::assertNothingSent();
    }

    /**
     * @param  list<string>  $units
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('commands')]
    public function test_commands_are_understood(string $text, string $intent, array $units = [], array $expected = []): void
    {
        $command = app(BotCommandParser::class)->parse($text);

        $this->assertNotNull($command);
        $this->assertSame($intent, $command->intent);
        $this->assertSame($units, $command->units->pluck('name')->all());
        foreach ($expected as $property => $value) {
            $this->assertSame($value, $command->{$property}, $property);
        }
    }

    /**
     * @return iterable<string, array<int, mixed>>
     */
    public static function commands(): iterable
    {
        yield 'menu' => ['Menu', BotCommand::MENU];
        yield 'bot' => ['bot', BotCommand::MENU];
        yield 'polite' => ['tolong kirimkan data Poasia dong pak', BotCommand::DATA, ['PLTD Poasia']];
        yield 'containerized' => ['data poasia containerized', BotCommand::DATA, ['PLTD Poasia Containerized']];
        yield 'kontainer' => ['status mesin kontainer', BotCommand::STATUS, ['PLTD Poasia Containerized']];
        yield 'with type' => ['cuaca PLTG Kolaka', BotCommand::WEATHER, ['PLTG Kolaka']];
        yield 'shared name' => ['data kolaka', BotCommand::DATA, ['PLTD Kolaka', 'PLTG Kolaka']];
        yield 'hour' => ['data poasia pukul 14.00', BotCommand::DATA, ['PLTD Poasia'], ['hour' => 14]];
        yield 'broadcast name' => ['laporan data engine poasia', BotCommand::DATA, ['PLTD Poasia']];
        yield 'report' => ['laporan k3 poasia november', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'k3', 'month' => 11, 'year' => null, 'project' => false]];
        yield 'project' => ['laporan project pemeliharaan poasia des 2025', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'har', 'month' => 12, 'year' => 2025, 'project' => true]];
        yield 'last month' => ['laporan pdm poasia bulan lalu', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'pdm', 'lastMonth' => true]];
        yield 'numeric month' => ['laporan operasi poasia 11/2026', BotCommand::REPORT, ['PLTD Poasia'], ['month' => 11, 'year' => 2026]];
        yield 'typing error' => ['data poasai', BotCommand::DATA, [], ['unknown' => ['poasai']]];
        yield 'beban shortcut' => ['beban poasia jam 14', BotCommand::DATA, ['PLTD Poasia'], ['hour' => 14]];
        yield 'kondisi shortcut' => ['kondisi poasia', BotCommand::STATUS, ['PLTD Poasia']];
        yield 'gangguan shortcut' => ['gangguan poasia', BotCommand::STATUS, ['PLTD Poasia']];
        yield 'absensi shortcut' => ['absensi pegawai poasia', BotCommand::ATTENDANCE, ['PLTD Poasia']];
        yield 'daftar unit' => ['daftar unit', BotCommand::UNITS];
        yield 'non project report' => ['laporan non project k3 poasia november', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'k3', 'month' => 11, 'pengusahaan' => true, 'project' => false]];
        yield 'pengusahaan report' => ['laporan pengusahaan operasi poasia 11/2026', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'operasi', 'month' => 11, 'year' => 2026, 'pengusahaan' => true]];
        yield 'project shorthand' => ['project operasi poasia november', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'operasi', 'month' => 11, 'project' => true]];
        yield 'last month kemarin' => ['lap operasi poasia bulan kemarin', BotCommand::REPORT, ['PLTD Poasia'], ['division' => 'operasi', 'lastMonth' => true]];
    }

    public function test_interactive_numbered_choices_and_new_non_ai_commands(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $admin->update(['phone' => '6281200000002']);

        // Bare number without an active menu is ignored and never stored.
        $this->chat('1', '6281200000002')->assertOk();
        Http::assertNothingSent();
        $this->assertSame(0, BotMessage::query()->count());

        // Menu registers numbered choices: replying "1" runs Data Engine prompt.
        $this->chat('menu', '6281200000002')->assertOk();
        $this->assertStringContainsString('*1.*', $this->answers()[0]);
        $this->chat('1', '6281200000002')->assertOk();
        $this->assertStringContainsString('*Unit yang mana?*', $this->answers()[1]);

        // Disambiguation prompt registers unit numbers: replying "2" picks the second unit.
        $this->chat('data kolaka', '6281200000002')->assertOk();
        $this->assertStringContainsString('Atau balas angka: *1*', $this->answers()[2]);
        $this->chat('2', '6281200000002')->assertOk();
        $this->assertStringContainsString('*Data Engine*', $this->answers()[3]);
        $this->assertStringContainsString('PLTG Kolaka', $this->answers()[3]);

        // Report prompt without division lets user reply with number.
        $this->fakeReport('%PDF-1.7 isi');
        $this->chat('laporan operasi poasia november')->assertOk();
        $this->assertStringContainsString('Laporan Project Operasi', $this->answers()[4]);

        $this->chat('daftar unit', '6281200000002')->assertOk();
        $this->assertStringContainsString('*Daftar Unit*', $this->answers()[6]);
        $this->assertStringContainsString('PLTD Poasia', $this->answers()[6]);

        $this->chat('absensi poasia', '6281200000002')->assertOk();
        $this->assertStringContainsString('*Rekap Absensi*', $this->answers()[7]);
    }

    public function test_explicit_non_project_and_project_report_commands(): void
    {
        $this->fakeReport('%PDF-1.7 isi');
        $tl = $this->userWithRole(RoleName::TeamLeaderK3, $this->kolaka);
        $tl->update(['phone' => '6281200000008']);

        $this->chat('laporan non project k3 kolaka 11/2026', '6281200000008')->assertOk();
        $this->assertStringContainsString('*Laporan K3 & Keamanan*', $this->answers()[0]);
        $this->assertStringNotContainsStringIgnoringCase('pengusahaan', preg_replace('#https?://\S+#', '', $this->answers()[0]));

        $this->chat('laporan project k3 pltd kolaka 11/2026', '6281200000008')->assertOk();
        $this->assertStringContainsString('*Laporan Project K3 & Keamanan*', $this->answers()[2]);
    }

    public function test_numbers_are_compared_in_one_form(): void
    {
        foreach (['081200000001', '+62 812-0000-0001', '62 0812 0000 0001', '81200000001', '6281200000001:12@s.whatsapp.net'] as $number) {
            $this->assertSame('6281200000001', BotNumbers::normalize($number), $number);
        }

        $this->assertNull(BotNumbers::normalize('-'));
        $this->assertNull(BotNumbers::normalize(null));
    }

    public function test_the_page_shows_the_bot_to_broadcast_managers_only(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->chat('menu');
        $this->chat('menu', '6281299999999');

        $this->actingAs($admin)->get(route('admin.broadcast.index', ['tab' => 'bot']))->assertInertia(fn ($page) => $page
            ->where('tab', 'bot')
            ->where('bot.enabled', true)
            ->where('bot.webhook', route('whatsapp.webhook', BotRunner::secret()))
            ->where('bot.accounts', 2)
            ->where('bot.messages.0.from', '6281299999999')
            ->where('bot.messages.0.status', 'refused')
            ->where('bot.messages.1.from', $this->operator->name)
            ->where('bot.messages.1.status', 'answered'));
        $this->actingAs($this->operator)->get(route('admin.broadcast.index'))->assertForbidden();

        config(['wa_broadcast.bot.enabled' => false]);
        $this->actingAs($admin)->get(route('admin.broadcast.index'))->assertInertia(fn ($page) => $page
            ->where('bot', ['enabled' => false, 'webhook' => null, 'accounts' => 0, 'ai' => null, 'messages' => []]));
    }
}
