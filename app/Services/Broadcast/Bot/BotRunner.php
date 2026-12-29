<?php

namespace App\Services\Broadcast\Bot;

use App\Enums\BotMessageStatus;
use App\Models\BotMessage;
use App\Models\User;
use App\Services\Broadcast\BroadcastGateways;
use App\Services\Broadcast\BroadcastRunner;
use App\Services\MaintenanceMode;
use App\Support\DetachedArtisan;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Bot WhatsApp (user, 2026-12-28): a registered account sends a command to the
 * broadcast number and gets data or a report back. It only reads. What a chat asks
 * is read by {@see BotQuestions}, with AI only when that has been set up.
 *
 * Fonnte posts every chat of the number to the webhook and sends it again up to
 * 15 times unless it gets a quick 200. So the webhook only keeps the command
 * (once, by its inbox id) and a process of its own answers it, as with the
 * broadcast ({@see BroadcastRunner}); in the web process when that cannot start.
 *
 * The number also belongs to a person: a chat that is not a command, a chat in a
 * group and a chat that is not text are neither answered nor stored.
 */
class BotRunner
{
    /** Under every answer, so nobody takes it for the person behind the number. */
    private const SIGNATURE = "\n\n_Bot KIT-SIPP_";

    private const COMMANDS_PER_WINDOW = 20;

    private const WINDOW_SECONDS = 600;

    /** Set until the started process has begun. */
    private const STARTING = 'bot:proses';

    private const START_WAIT_SECONDS = 12;

    /** One report at a time: it takes much memory. */
    private const REPORT_LOCK = 'bot:laporan';

    private const REPORT_SECONDS = 900;

    /** A command not answered for this long is given up: the answer would come out of nowhere. */
    private const STALE_MINUTES = 15;

    private const KEEP_DAYS = 90;

    public function __construct(
        private readonly BotQuestions $questions,
        private readonly BotNumbers $numbers,
        private readonly BotAnswers $answers,
        private readonly BotReportPdf $reports,
        private readonly BroadcastGateways $gateways,
        private readonly MaintenanceMode $maintenance,
        private readonly BotChoices $choices,
    ) {}

    public static function enabled(): bool
    {
        return (bool) config('wa_broadcast.bot.enabled');
    }

    /** The part of the webhook address only Fonnte knows; made from APP_KEY, so there is nothing more to keep. */
    public static function secret(): string
    {
        return substr(hash_hmac('sha256', 'whatsapp-bot', (string) config('app.key')), 0, 40);
    }

    /**
     * A chat that reached the number.
     *
     * @param  array<array-key, mixed>  $chat  as Fonnte posts it
     */
    public function receive(array $chat): void
    {
        $text = is_string($chat['message'] ?? null) ? trim($chat['message']) : '';
        $sender = is_scalar($chat['sender'] ?? null) ? (string) $chat['sender'] : '';
        $inGroup = str_contains($sender, '@g.us') || filled($chat['member'] ?? null);
        $number = BotNumbers::normalize($sender);

        $resolved = $number !== null ? $this->choices->resolve($number, $text) : null;

        if ($inGroup || $number === null || ($resolved === null && ! $this->questions->accepts($text))) {
            return;
        }

        $effectiveText = $resolved ?? $text;
        $id = is_scalar($chat['inboxid'] ?? null) && filled($chat['inboxid'])
            ? (string) $chat['inboxid']
            : sha1($number.'|'.$text.'|'.(is_scalar($chat['timestamp'] ?? null) ? $chat['timestamp'] : ''));
        $key = Str::limit("fonnte|{$id}", 100, '');

        if (BotMessage::query()->where('inbox_key', $key)->exists()
            || ! RateLimiter::attempt("bot:{$number}", self::COMMANDS_PER_WINDOW, fn (): bool => true, self::WINDOW_SECONDS)) {
            return;
        }

        $accounts = $this->numbers->accounts($number);
        $message = BotMessage::query()->createOrFirst(['inbox_key' => $key], [
            'user_id' => $accounts->count() === 1 ? $accounts->first()->id : null,
            'sender' => $number,
            'text' => $effectiveText,
            'status' => BotMessageStatus::Pending,
        ]);

        if ($message->wasRecentlyCreated) {
            $this->answerAfterResponse();
        }
    }

    /** Answers every waiting command; several of these may run at the same time. */
    public function run(): int
    {
        Cache::forget(self::STARTING);
        $this->giveUpOld();

        for ($answered = 0; ($message = $this->claim()) !== null; $answered++) {
            $this->answer($message);
        }

        return $answered;
    }

    public static function hasWaiting(): bool
    {
        return BotMessage::query()->where('status', BotMessageStatus::Pending)->exists();
    }

    private function answer(BotMessage $message): void
    {
        try {
            $user = $message->user;

            if ($user === null || ! $user->is_active || $user->isLockedOut()) {
                $this->refuse($message);

                return;
            }

            if ($this->maintenance->isEnabled() && ! $user->isSuperAdmin()) {
                $this->finish($message, $this->say($message, "*KIT-SIPP sedang dalam pemeliharaan*\nSilakan coba lagi nanti."));

                return;
            }

            $now = Carbon::now(config('wa_broadcast.timezone'));
            $command = $this->questions->command($message->text, $now);
            if ($command === null) {
                $this->close($message, BotMessageStatus::Failed, 'Perintah tidak dapat dibaca.');

                return;
            }

            $message->read_by_ai = $command->byAi;
            $reply = $this->answers->to($user, $command, $now, $message->sender);
            $error = $this->say($message, $reply->text);

            if ($error === null && $reply->report !== null) {
                $error = $this->sendReport($message, $user, $reply->report);
            }

            $this->finish($message, $error);
        } catch (Throwable $exception) {
            report($exception);
            $this->close($message, BotMessageStatus::Failed, 'Terjadi kesalahan saat menyusun jawaban.');
            rescue(fn () => $this->say($message, "*Jawaban gagal disusun*\nSilakan coba lagi, atau buka langsung di aplikasi."));
        }
    }

    /**
     * @return string|null what went wrong; null = sent
     */
    private function sendReport(BotMessage $message, User $user, BotReport $report): ?string
    {
        try {
            $pdf = Cache::lock(self::REPORT_LOCK, self::REPORT_SECONDS)->block(self::REPORT_SECONDS, fn (): ?string => $this->reports->of($user, $report));
        } catch (LockTimeoutException) {
            $this->say($message, "*{$report->title}*\nServer sedang menyiapkan laporan lain. Silakan minta lagi beberapa menit lagi.");

            return 'Laporan lain masih disiapkan.';
        }

        $title = "*{$report->title}*\n{$report->place}, {$report->period}";
        $link = "Buka di aplikasi:\n{$report->pdfUrl}";

        if ($pdf === null) {
            $this->say($message, "{$title}\n\nBerkasnya tidak dapat dibuat. {$link}");

            return 'PDF tidak dapat dibuat.';
        }

        $limit = max(1, (int) config('wa_broadcast.bot.max_file_mb', 10));
        if (strlen($pdf) > $limit * 1024 * 1024) {
            return $this->say($message, "{$title}\n\nUkuran berkasnya ".number_format(strlen($pdf) / 1048576, 1, ',', '.')." MB, melebihi batas kirim {$limit} MB. {$link}");
        }

        // On a package without attachments Fonnte delivers only the text, so the text always says where the file is.
        $result = $this->gateways->chain()[0]->sendPdf($message->sender, "{$title}\n\n{$link}".self::SIGNATURE, $pdf, $report->filename());
        if ($result->sent) {
            $message->document = $report->filename();

            return null;
        }

        $this->say($message, "{$title}\n\nBerkasnya gagal dikirim. {$link}");

        return $result->error ?? 'Berkas gagal dikirim.';
    }

    /** A number of no account, or of several: told once a day, never given data. */
    private function refuse(BotMessage $message): void
    {
        if ($message->user?->isLockedOut() === true) {
            if (Cache::add("bot:ditolak:{$message->sender}", true, now()->addDay())) {
                $this->say($message, "*Akses unit Anda belum dibuka*\nHubungi admin KIT-SIPP.");
            }
            $this->close($message, BotMessageStatus::Refused, 'Akses unit akun ini belum dibuka.');

            return;
        }

        $several = $this->numbers->accounts($message->sender)->count() > 1;

        if (Cache::add("bot:ditolak:{$message->sender}", true, now()->addDay())) {
            $this->say($message, $several
                ? "*Nomor ini dipakai beberapa akun*\nMinta admin KIT-SIPP menyisakan nomor ini di satu akun saja."
                : "*Nomor belum terdaftar*\nMinta admin KIT-SIPP mengisi nomor ini di data akun Anda.");
        }

        $this->close($message, BotMessageStatus::Refused, $several ? 'Nomor dipakai lebih dari satu akun aktif.' : 'Nomor tidak ada di akun aktif mana pun.');
    }

    /**
     * @return string|null what went wrong; null = sent
     */
    private function say(BotMessage $message, string $text): ?string
    {
        $result = $this->gateways->chain()[0]->send($message->sender, $text.self::SIGNATURE);

        return $result->sent ? null : ($result->error ?? 'Jawaban gagal dikirim.');
    }

    private function finish(BotMessage $message, ?string $error): void
    {
        $this->close($message, $error === null ? BotMessageStatus::Answered : BotMessageStatus::Failed, $error);
    }

    private function close(BotMessage $message, BotMessageStatus $status, ?string $error = null): void
    {
        $message->fill(['status' => $status, 'error' => $error, 'answered_at' => $status === BotMessageStatus::Answered ? now() : null])->save();
    }

    /** The oldest waiting command, taken by this process only. */
    private function claim(): ?BotMessage
    {
        while (($id = BotMessage::query()->where('status', BotMessageStatus::Pending)->orderBy('id')->value('id')) !== null) {
            if (BotMessage::query()->whereKey($id)->where('status', BotMessageStatus::Pending)->update(['status' => BotMessageStatus::Working]) === 1) {
                return BotMessage::query()->with('user')->find($id);
            }
        }

        return null;
    }

    private function giveUpOld(): void
    {
        BotMessage::query()->where('status', BotMessageStatus::Pending)->where('created_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => BotMessageStatus::Failed, 'error' => 'Tidak sempat dijawab: proses di server tidak berjalan.']);
        // A report may wait for another one and then still take its own time.
        BotMessage::query()->where('status', BotMessageStatus::Working)->where('updated_at', '<', now()->subSeconds(2 * self::REPORT_SECONDS))
            ->update(['status' => BotMessageStatus::Failed, 'error' => 'Terhenti di server sebelum selesai.']);
        BotMessage::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS))->delete();
    }

    private function answerAfterResponse(): void
    {
        defer(function (): void {
            @ignore_user_abort(true);
            @set_time_limit(0);

            if (! $this->startProcess()) {
                rescue(fn () => $this->run());
            }
        }, 'bot-jawab');
    }

    /** True once a process of its own has taken the answering over. */
    private function startProcess(): bool
    {
        if (! config('wa_broadcast.detached')) {
            return false;
        }

        Cache::put(self::STARTING, true, 60);

        try {
            DetachedArtisan::start('bot:jawab');
        } catch (Throwable $exception) {
            Cache::forget(self::STARTING);
            Log::warning('Bot process could not start; answering in the web process.', ['error' => $exception->getMessage()]);

            return false;
        }

        $deadline = microtime(true) + self::START_WAIT_SECONDS;
        while (microtime(true) < $deadline) {
            if (! Cache::has(self::STARTING)) {
                return true;
            }

            usleep(200_000);
        }

        Log::warning('Bot process did not start in time; answering in the web process.');

        return Cache::pull(self::STARTING) === null;
    }
}
