<?php

namespace Tests\Feature\Admin;

use App\Enums\BotMessageStatus;
use App\Enums\RoleName;
use App\Models\BotMessage;
use App\Models\Machine;
use App\Models\ServiceUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\Bot\BotCommand;
use App\Services\Broadcast\Bot\BotInterpreter;
use App\Services\Broadcast\Bot\BotQuestions;
use App\Services\Broadcast\Bot\BotReport;
use App\Services\Broadcast\Bot\BotReportPdf;
use App\Services\Broadcast\Bot\BotRunner;
use App\Services\Broadcast\Bot\ClaudeBotInterpreter;
use GuzzleHttp\Client as HttpClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request as HttpRequest;
use GuzzleHttp\Psr7\Response as HttpResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\InteractsWithAccessControl;
use Tests\TestCase;

/**
 * Bot WhatsApp tahap 2 (user, 2026-12-28): free sentences read by Claude. Off
 * without a key; then, and whenever the AI fails, the bot answers as in stage 1.
 * The real SDK runs here, only its HTTP client is a stand-in.
 */
class BotAiTest extends TestCase
{
    use InteractsWithAccessControl, RefreshDatabase;

    private const PHONE = '6281200000001';

    private const KEY = 'kunci-uji-rahasia';

    private const QUESTION = 'bot, berapa beban poasia jam 2 siang?';

    private User $operator;

    private MockHandler $claude;

    /** @var array<int, array{request: HttpRequest}> */
    private array $asked = [];

    /** @var list<string> */
    private array $logged = [];

    private int $inbox = 100;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'wa_broadcast.bot.enabled' => true,
            'wa_broadcast.bot.ai.key' => self::KEY,
            'wa_broadcast.bot.ai.model' => 'claude-opus-5-6',
            'wa_broadcast.bot.ai.daily_limit' => 200,
            'wa_broadcast.driver' => 'fonnte',
            'wa_broadcast.fonnte.token' => 'token-utama',
            'wa_broadcast.fonnte.backup_token' => null,
            'inertia.ssr.enabled' => false,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-12-28 14:30', 'Asia/Makassar'));
        Http::preventStrayRequests();
        Http::fake(['api.fonnte.com/send' => Http::response(['status' => true, 'id' => ['1']])]);
        Event::listen(MessageLogged::class, function (MessageLogged $log): void {
            $this->logged[] = $log->message.' '.json_encode($log->context);
        });

        $this->claude = new MockHandler;
        $stack = HandlerStack::create($this->claude);
        $stack->push(Middleware::history($this->asked));
        $this->app->bind(BotInterpreter::class, fn (): BotInterpreter => new ClaudeBotInterpreter(new HttpClient(['handler' => $stack])));

        $this->seedAccessControl();
        $poasia = $this->unit('PLTD Poasia', 'UL PLTD Poasia');
        $this->unit('PLTD Wua-Wua', 'UL PLTD Wua-Wua');
        $this->operator = $this->userWithRole(RoleName::KoordinatorOperasi, $poasia);
        $this->operator->update(['phone' => '0812-0000-0001', 'name' => 'Nama Rahasia']);
    }

    private function unit(string $name, string $ul): Unit
    {
        $unit = Unit::factory()->create(['name' => $name, 'service_unit_id' => ServiceUnit::factory()->create(['name' => $ul])->id, 'is_active' => true]);
        Machine::factory()->create(['unit_id' => $unit->id, 'name' => 'MESIN #1', 'is_active' => true, 'capacity_kw' => 1000, 'daya_mampu_netto_kw' => 800]);

        return $unit;
    }

    private function chat(string $text, string $sender = self::PHONE): void
    {
        $this->postJson(route('whatsapp.webhook', BotRunner::secret()), ['sender' => $sender, 'message' => $text, 'inboxid' => (string) $this->inbox++])->assertOk();
    }

    /** @return list<string> */
    private function answers(): array
    {
        return Http::recorded()->map(fn (array $pair): string => (string) ($pair[0]->isMultipart()
            ? collect($pair[0]->data())->firstWhere('name', 'message')['contents'] ?? ''
            : $pair[0]['message'] ?? ''))->values()->all();
    }

    /**
     * @param  array<string, mixed>  $reading
     */
    private function willRead(array $reading, string $stopReason = 'end_turn'): void
    {
        $reading += ['units' => [], 'hour' => null, 'yesterday' => false, 'division' => 'tidak_disebut', 'project' => false, 'month' => null, 'year' => null];
        $this->claude->append($this->message(json_encode($reading), $stopReason));
    }

    private function message(string $text, string $stopReason = 'end_turn'): HttpResponse
    {
        return new HttpResponse(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6',
            'content' => [['type' => 'thinking', 'thinking' => '', 'signature' => 'x'], ['type' => 'text', 'text' => $text, 'citations' => null]],
            'stop_reason' => $stopReason, 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]));
    }

    private function refusal(int $status, string $type): HttpResponse
    {
        return new HttpResponse($status, ['Content-Type' => 'application/json', 'x-should-retry' => 'false'], json_encode(['type' => 'error', 'error' => ['type' => $type, 'message' => 'rincian dari layanan']]));
    }

    public function test_a_free_sentence_gets_the_data_of_the_application(): void
    {
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Poasia'], 'hour' => 14]);

        $this->chat(self::QUESTION);

        $this->assertCount(1, $this->asked);
        $this->assertStringContainsString('*Data Engine*', $this->answers()[0]);
        $this->assertStringContainsString('pukul 14.00 Wita', $this->answers()[0]);
        $this->assertStringContainsString('Poasia', $this->answers()[0]);
        $message = BotMessage::query()->sole();
        $this->assertSame(BotMessageStatus::Answered, $message->status);
        $this->assertTrue($message->read_by_ai);
    }

    public function test_only_the_question_the_unit_names_and_the_time_leave_the_server(): void
    {
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Poasia']]);

        $this->chat(self::QUESTION);

        $request = $this->asked[0]['request'];
        $body = json_decode((string) $request->getBody(), true);
        $this->assertSame('api.anthropic.com', $request->getUri()->getHost());
        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        $this->assertSame('Bearer '.self::KEY, $request->getHeaderLine('Authorization'));
        $this->assertSame('claude-opus-5-6', $body['model']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $schema = $body['output_config']['format']['schema'];
        $this->assertSame(['PLTD Poasia', 'PLTD Wua-Wua'], collect($schema['properties']['units']['items']['enum'])->sort()->values()->all());
        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame([['role' => 'user', 'content' => "Now: 2026-12-28 14:30, Monday\n\n<question>\nberapa beban poasia jam 2 siang?\n</question>"]], $body['messages']);
        $this->assertStringNotContainsString('81200000001', (string) $request->getBody());
        $this->assertStringNotContainsString('Nama Rahasia', (string) $request->getBody());
    }

    /**
     * @param  string|null  $answer  part of the answer; null = none
     */
    #[DataProvider('chatsWithoutAi')]
    public function test_commands_and_other_chats_never_go_to_the_ai(string $text, ?string $answer): void
    {
        $this->chat($text);

        $this->assertCount(0, $this->asked);
        $this->assertCount($answer === null ? 0 : 1, $this->answers());
        $this->assertDatabaseCount('bot_messages', $answer === null ? 0 : 1);
        if ($answer !== null) {
            $this->assertStringContainsString($answer, $this->answers()[0]);
            $this->assertFalse(BotMessage::query()->sole()->read_by_ai);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string|null}>
     */
    public static function chatsWithoutAi(): array
    {
        return [
            'perintah' => ['data poasia jam 14', '*Data Engine*'],
            'perintah dengan awalan' => ['bot data poasia jam 14', '*Data Engine*'],
            'menu' => ['menu', '*Bot KIT-SIPP*'],
            'hanya memanggil' => ['bot', '*Bot KIT-SIPP*'],
            'nama unit salah ketik' => ['data poasiaa', 'tidak dikenal'],
            'chat biasa' => ['pak, beban poasia jam 14 berapa ya?', null],
            'kata yang mirip awalan' => ['botol oli sudah sampai di gudang?', null],
            'beberapa baris' => ["bot, tolong\nbaca ini", null],
            'terlalu panjang' => ['bot, '.str_repeat('panjang ', 40), null],
        ];
    }

    public function test_an_unregistered_number_never_reaches_the_ai(): void
    {
        $this->chat(self::QUESTION, '6281299999999');

        $this->assertCount(0, $this->asked);
        $this->assertStringContainsString('Nomor belum terdaftar', $this->answers()[0]);
    }

    public function test_the_ai_opens_no_other_unit(): void
    {
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Wua-Wua']]);

        $this->chat('bot, berapa beban wua wua?');

        $this->assertStringContainsString('Akun Anda tidak memiliki akses ke data ini untuk PLTD Wua-Wua', $this->answers()[0]);
    }

    public function test_a_report_is_made_from_a_free_sentence(): void
    {
        $this->mock(BotReportPdf::class, fn (MockInterface $mock) => $mock->shouldReceive('of')->once()
            ->withArgs(fn (User $user, BotReport $report): bool => $user->is($this->operator) && $report->period === 'November 2026')
            ->andReturn('%PDF-1.7'));
        $this->willRead(['intent' => 'laporan', 'units' => ['PLTD Poasia'], 'division' => 'operasi', 'month' => 11, 'year' => 2026, 'hour' => 9]);

        $this->chat('bot, saya butuh berkas operasi poasia yang bulan kemarin');

        $this->assertCount(2, $this->answers());
        $this->assertSame(BotMessageStatus::Answered, BotMessage::query()->sole()->status);
    }

    public function test_a_question_the_application_cannot_answer_is_told_so(): void
    {
        $this->willRead(['intent' => 'tidak_ada']);

        $this->chat('bot, kenapa mesin 3 sering gangguan?');

        $this->assertStringStartsWith("*Pertanyaan itu belum dapat dijawab*\n\n*Bot KIT-SIPP*", $this->answers()[0]);
        $this->assertStringContainsString('*bot, berapa beban poasia jam 14?*', $this->answers()[0]);
    }

    public function test_a_question_longer_than_a_command_is_read(): void
    {
        $this->willRead(['intent' => 'status']);
        $text = 'bot, tolong lihatkan keadaan semua mesin di tempat saya sekarang, karena besok pagi saya harus menjelaskannya di rapat bersama manajer unit';
        $this->assertGreaterThan(120, mb_strlen($text));

        $this->chat($text);

        $this->assertStringContainsString('*Status Mesin PLTD Poasia*', $this->answers()[0]);
        $this->assertSame($text, BotMessage::query()->sole()->text);
    }

    public function test_without_a_key_the_bot_is_the_one_without_ai(): void
    {
        config(['wa_broadcast.bot.ai.key' => '']);

        $this->chat(self::QUESTION);
        $this->chat('bot, '.str_repeat('panjang ', 20));
        $this->chat('bot, data poasia minggu lalu');

        $this->assertCount(0, $this->asked);
        $this->assertCount(2, $this->answers());
        $this->assertStringStartsWith("*Bot KIT-SIPP*\nKetik salah satu perintah ini:", $this->answers()[0]);
        $this->assertStringNotContainsString('kalimat biasa', $this->answers()[0]);
        $this->assertStringContainsString('tidak dikenal', $this->answers()[1]);
        $this->assertFalse(BotMessage::query()->where('read_by_ai', true)->exists());
    }

    /**
     * @param  array<string, mixed>|int|string  $answer
     */
    #[DataProvider('failures')]
    public function test_when_the_ai_fails_the_bot_answers_as_without_it(array|int|string $answer, string $error): void
    {
        match (true) {
            is_int($answer) => $this->claude->append($this->refusal($answer, 'error'), $this->refusal($answer, 'error')),
            $answer === 'putus' => $this->claude->append(...array_fill(0, 2, new ConnectException('putus', new HttpRequest('POST', '/')))),
            is_string($answer) => $this->claude->append($this->message($answer)),
            default => $this->willRead(array_diff_key($answer, ['stop' => 1]), $answer['stop'] ?? 'end_turn'),
        };

        $this->chat(self::QUESTION);

        $this->assertStringStartsWith("*Bot KIT-SIPP*\nKetik salah satu perintah ini:", $this->answers()[0]);
        $message = BotMessage::query()->sole();
        $this->assertSame(BotMessageStatus::Answered, $message->status);
        $this->assertFalse($message->read_by_ai);
        $status = app(BotQuestions::class)->status();
        $this->assertFalse($status['working']);
        $this->assertStringContainsString($error, $status['error']);
        // The exceptions of the SDK hold the request: neither the key nor the question may reach the log.
        $this->assertStringNotContainsString(self::KEY, implode("\n", $this->logged));
        $this->assertStringNotContainsString('beban poasia', implode("\n", $this->logged));
    }

    /**
     * @return array<string, array{0: array<string, mixed>|int|string, 1: string}>
     */
    public static function failures(): array
    {
        return [
            'kunci ditolak' => [401, 'WA_BOT_AI_KEY'],
            'tagihan' => [402, 'Billing'],
            'permintaan ditolak' => [400, 'HTTP 400'],
            'model salah' => [404, 'WA_BOT_AI_MODEL'],
            'batas akun' => [429, 'Batas pemakaian'],
            'layanan sibuk' => [529, 'HTTP 529'],
            'tidak terhubung' => ['putus', 'tidak dapat dihubungi'],
            'bukan json' => ['maaf, saya tidak tahu', 'tidak memberi jawaban'],
            'ditolak model' => [['intent' => 'data', 'stop' => 'refusal'], 'tidak memberi jawaban'],
            'jawaban terpotong' => [['intent' => 'data', 'stop' => 'max_tokens'], 'tidak memberi jawaban'],
            'di luar skema' => [['intent' => 'data', 'stop' => 'schema_enforcement_failed'], 'tidak memberi jawaban'],
            'permintaan tidak dikenal' => [['intent' => 'hapus'], 'tidak dikenal aplikasi'],
            'unit tidak ada' => [['intent' => 'data', 'units' => ['PLTD Lain']], 'tidak dikenal aplikasi'],
            'jam tidak ada' => [['intent' => 'data', 'units' => ['PLTD Poasia'], 'hour' => 30], 'tidak dikenal aplikasi'],
            'bulan tidak ada' => [['intent' => 'laporan', 'division' => 'k3', 'month' => 13], 'tidak dikenal aplikasi'],
        ];
    }

    public function test_above_the_daily_limit_nothing_is_asked(): void
    {
        config(['wa_broadcast.bot.ai.daily_limit' => 1]);
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Poasia']]);

        $this->chat(self::QUESTION);
        $this->chat(self::QUESTION);

        $this->assertCount(1, $this->asked);
        $this->assertStringContainsString('*Data Engine*', $this->answers()[0]);
        $this->assertStringContainsString('*Bot KIT-SIPP*', $this->answers()[1]);
        $this->assertSame(1, app(BotQuestions::class)->status()['asked_today']);

        Carbon::setTestNow(Carbon::parse('2026-12-29 07:30', 'Asia/Makassar'));
        $this->assertSame(0, app(BotQuestions::class)->status()['asked_today']);
    }

    public function test_the_answers_are_no_questions_themselves(): void
    {
        $questions = app(BotQuestions::class);
        $this->willRead(['intent' => 'tidak_ada']);
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Poasia']]);

        $this->chat('bot, kenapa begitu?');
        $this->chat(self::QUESTION);

        $this->assertCount(2, $this->answers());
        foreach ($this->answers() as $answer) {
            $this->assertFalse($questions->accepts($answer));
        }
    }

    public function test_the_page_shows_the_ai_without_its_key(): void
    {
        $admin = $this->userWithRole(RoleName::SuperAdmin);
        $this->willRead(['intent' => 'data', 'units' => ['PLTD Poasia']]);
        $this->chat(self::QUESTION);

        $response = $this->actingAs($admin)->get(route('admin.broadcast.index', ['tab' => 'bot']))->assertOk();

        $response->assertInertia(fn ($page) => $page->where('bot.ai.configured', true)->where('bot.ai.working', true)->where('bot.ai.asked_today', 1)->where('bot.messages.0.read_by_ai', true));
        $this->assertStringNotContainsString(self::KEY, (string) $response->getContent());

        config(['wa_broadcast.bot.ai.key' => null]);
        $this->actingAs($admin)->get(route('admin.broadcast.index', ['tab' => 'bot']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('bot.ai.configured', false)->where('bot.ai.working', null));
    }

    public function test_a_command_read_by_ai_keeps_only_what_belongs_to_it(): void
    {
        $this->willRead(['intent' => 'cuaca', 'units' => ['PLTD Poasia'], 'hour' => 9, 'yesterday' => true, 'division' => 'k3', 'month' => 3]);

        $command = app(BotQuestions::class)->command('bot, hujan tidak di poasia?', Carbon::now('Asia/Makassar'));

        $this->assertSame(BotCommand::WEATHER, $command->intent);
        $this->assertSame([null, false, null, null], [$command->hour, $command->yesterday, $command->division, $command->month]);
        $this->assertTrue($command->byAi);
    }
}
