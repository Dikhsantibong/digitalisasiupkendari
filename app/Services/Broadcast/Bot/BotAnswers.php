<?php

namespace App\Services\Broadcast\Bot;

use App\Enums\MachineStatus;
use App\Enums\PermissionName;
use App\Enums\ReportModule;
use App\Models\Unit;
use App\Models\User;
use App\Services\Broadcast\BroadcastContext;
use App\Services\Broadcast\EngineReport;
use App\Services\Broadcast\MessageComposer;
use App\Services\Broadcast\UnitWeather;
use App\Services\Dashboard\SuperAdminOversight;
use App\Services\Operasi\Reports\ReportRegistry;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The answer to a command, for the account that asked: only what its role and
 * its units may see in the application. It reads, it never changes anything.
 * Every figure comes from the service that also fills the pages and the
 * broadcast ({@see EngineReport}, {@see SuperAdminOversight}).
 */
class BotAnswers
{
    /** The audit of today's logsheet starts when the morning shift has begun (SuperAdminOversight). */
    private const LOGSHEET_FROM_HOUR = 9;

    /** The forms of a report per divisi: laporan per bidang (TL & Staf, per UL) and Laporan Project (per unit). */
    private const REPORTS = [
        'operasi' => [ReportModule::OperasiPengusahaan, ReportModule::Operasi],
        'har' => [ReportModule::HarPengusahaan, ReportModule::Har],
        'k3' => [ReportModule::K3Pengusahaan, ReportModule::K3],
        'logistik' => [null, ReportModule::Logistik],
        'pdm' => [null, ReportModule::Pdm],
    ];

    /** What to type for a divisi. */
    private const DIVISION_WORDS = ['operasi' => 'operasi', 'har' => 'pemeliharaan', 'k3' => 'k3', 'logistik' => 'logistik', 'pdm' => 'pdm'];

    public function __construct(
        private readonly BotUnits $units,
        private readonly EngineReport $engines,
        private readonly MessageComposer $composer,
        private readonly UnitWeather $weather,
        private readonly SuperAdminOversight $oversight,
        private readonly ReportRegistry $operasiReports,
        private readonly ReportWorkflowService $workflows,
        private readonly BotQuestions $questions,
    ) {}

    public function to(User $user, BotCommand $command, Carbon $now): BotReply
    {
        if ($command->intent === BotCommand::MENU) {
            return new BotReply(($command->byAi ? "*Pertanyaan itu belum dapat dijawab*\n\n" : '').$this->menu($user));
        }

        if ($command->unknown !== []) {
            return new BotReply($this->unknownUnit($user, $command));
        }

        return match ($command->intent) {
            BotCommand::DATA => new BotReply($this->data($user, $command, $now)),
            BotCommand::STATUS => new BotReply($this->status($user, $command, $now)),
            BotCommand::WEATHER => new BotReply($this->weather($user, $command, $now)),
            BotCommand::LOGSHEET => new BotReply($this->logsheet($user, $command, $now)),
            default => $this->report($user, $command, $now),
        };
    }

    /** The commands this account can use. */
    public function menu(User $user): string
    {
        $unit = $this->visible($user)->first();
        if ($unit === null) {
            return "*Bot KIT-SIPP*\nAkun Anda belum ditugaskan pada unit mana pun.";
        }

        $name = $this->units->typed($unit);
        $lines = [];
        if ($user->hasPermissionTo(PermissionName::OperatorLogsheetView)) {
            $lines = [
                "*data {$name}*\nData tiap mesin pada jam terakhir. Jam lain: *data {$name} jam 14*",
                "*status mesin*\nStatus mesin semua unit. Satu unit: *status mesin {$name}*",
                "*logsheet*\nMesin yang logsheetnya belum lengkap hari ini.",
            ];
        }
        if ($this->weather->configured()) {
            $lines[] = "*cuaca {$name}*\nCuaca terkini di unit.";
        }

        $divisions = $this->divisions($user);
        if ($divisions !== []) {
            $month = Str::lower(Indonesian::monthName((int) now(config('wa_broadcast.timezone'))->month));
            $lines[] = "*laporan {$divisions[0]} {$name} {$month}*\nBerkas PDF laporan bulanan. Bidang: ".implode(', ', $divisions).'.';

            // Whoever may open both forms of a divisi gets the one per bidang; the other has to be named.
            $both = array_search(true, array_map(fn (array $forms): bool => $forms[0] !== null && $user->hasPermissionTo($forms[0]->viewPermission()) && $user->hasPermissionTo($forms[1]->viewPermission()), self::REPORTS), true);
            if ($both !== false) {
                $lines[] = '*laporan project '.self::DIVISION_WORDS[$both]." {$name} {$month}*\nLaporan Project dari bidang yang sama.";
            }
        }

        if ($lines === []) {
            return "*Bot KIT-SIPP*\nAkun Anda tidak memiliki akses ke data atau laporan yang dapat diminta di sini.";
        }

        if ($this->questions->configured()) {
            $example = $user->hasPermissionTo(PermissionName::OperatorLogsheetView) ? "berapa beban {$name} jam 14?" : 'minta '.$this->reportExample($user, $divisions[0] ?? 'k3', Carbon::now(config('wa_broadcast.timezone')));
            $lines[] = "*bot, {$example}*\nPertanyaan dengan kalimat biasa. Awali dengan kata bot.";
        }

        return "*Bot KIT-SIPP*\nKetik salah satu perintah ini:\n\n".implode("\n\n", $lines);
    }

    private function data(User $user, BotCommand $command, Carbon $now): string
    {
        $unit = $this->oneUnit($user, $command, BotCommand::DATA);
        if (is_string($unit)) {
            return $unit;
        }

        [$date, $slot] = $this->moment($command, $now);
        // The weather is the weather of now, so it only belongs to the data of now.
        $weather = $command->hour === null && ! $command->yesterday ? "\n\n\n[[blok:cuaca]]" : '';

        return $this->composer->compose("*Data Engine*\n{tanggal_panjang}, pukul {jam} Wita\n\n[[blok:data_engine]]{$weather}", new BroadcastContext($date, $unit, $slot));
    }

    private function status(User $user, BotCommand $command, Carbon $now): string
    {
        $units = $this->someUnits($user, $command);
        if (is_string($units)) {
            return $units;
        }

        [$date, $slot] = $this->moment($command, $now);
        $reports = $units->map(fn (Unit $unit): array => [$unit, $this->engines->of($unit, $date, $slot)['machines']]);
        $time = $this->day($date).', pukul '.str_replace(':', '.', $slot).' Wita';

        if ($units->count() === 1) {
            [$unit, $machines] = $reports->first();
            $lines = array_map(fn (array $machine): string => "- {$machine['name']}: ".implode(', ', array_filter([
                $machine['status'] ?? 'belum ada status',
                $machine['load'] === null ? null : self::number($machine['load']).' kW',
                $machine['note'],
            ])), $machines);

            return "*Status Mesin {$unit->name}*\n{$time}\n\n".implode("\n", $lines)."\n\nOperasi ".self::running($machines).' dari '.count($machines).' mesin';
        }

        $lines = $reports->map(function (array $report): string {
            [$unit, $machines] = $report;
            $disturbed = array_column(array_filter($machines, fn (array $machine): bool => $machine['status'] === MachineStatus::Fo->value), 'name');

            return "- {$unit->name}: ".self::running($machines).' dari '.count($machines).' operasi'.($disturbed === [] ? '' : '. Gangguan (FO): '.implode(', ', $disturbed));
        });

        return "*Status Mesin*\n{$time}\n\n".$lines->implode("\n");
    }

    private function weather(User $user, BotCommand $command, Carbon $now): string
    {
        if (! $this->weather->configured()) {
            return "*Cuaca*\nData cuaca belum diaktifkan di aplikasi.";
        }

        $unit = $this->oneUnit($user, $command, BotCommand::WEATHER, needsLogsheet: false);

        return is_string($unit) ? $unit : $this->composer->compose("*Cuaca*\n[[blok:cuaca]]", new BroadcastContext($now->copy()->startOfDay(), $unit));
    }

    private function logsheet(User $user, BotCommand $command, Carbon $now): string
    {
        $units = $this->someUnits($user, $command);
        if (is_string($units)) {
            return $units;
        }

        $day = $now->hour < self::LOGSHEET_FROM_HOUR ? $now->copy()->subDay() : $now->copy();
        $found = $this->oversight->buildForPeriod($units, $day->month, $day->year, ['operasi'], '7d', PHP_INT_MAX, $now)['logsheet_issues']['items'];
        $issues = collect($found)->where('date', $day->toDateString())->groupBy('unit_id');
        $time = $this->day($day).($day->isSameDay($now) ? ', sampai pukul '.$now->format('H.i').' Wita' : '');

        if ($issues->isEmpty()) {
            return "*Logsheet lengkap*\n{$time}\n\n".($units->count() === 1 ? "{$units->first()->name} sudah lengkap." : "Semua {$units->count()} unit sudah lengkap.");
        }

        $lines = $issues->map(fn (Collection $machines): string => "- {$machines->first()['unit_name']}: ".$machines->map(fn (array $issue): string => $issue['machine_name'].match (true) {
            $issue['missing_slots_count'] > 0 => " ({$issue['missing_slots_count']} jam)",
            $issue['issue_type'] === 'stop_tanpa_status' => ' (status belum diperbarui)',
            default => ' (tanpa status mesin)',
        })->implode(', '));
        $complete = $units->count() - $issues->count();

        return "*Logsheet belum lengkap*\n{$time}\n\n".$lines->implode("\n").($complete > 0 ? "\n\nSudah lengkap: {$complete} unit" : '');
    }

    private function report(User $user, BotCommand $command, Carbon $now): BotReply
    {
        $divisions = $this->divisions($user);
        if ($divisions === []) {
            return new BotReply("*Laporan*\nAkun Anda tidak memiliki akses ke laporan.");
        }

        if ($command->division === null) {
            return new BotReply("*Laporan*\nSebutkan bidangnya: ".implode(', ', $divisions).".\nContoh: *".$this->reportExample($user, $divisions[0], $now).'*');
        }

        [$perField, $project] = self::REPORTS[$command->division];
        $module = ! $command->project && $perField !== null && $user->hasPermissionTo($perField->viewPermission()) ? $perField : $project;

        [$month, $year] = $this->period($command, $now);
        $period = Indonesian::monthName($month)." {$year}";

        $candidates = $this->candidates($user, $command, needsAccess: false);
        // Of a shared name only the units this account may read are worth asking about.
        if ($candidates->count() > 1 && $command->units->isNotEmpty()) {
            $candidates = $candidates->filter(fn (Unit $unit): bool => $this->mayRead($user, $module, $unit, $month, $year))->values();
        }
        if ($candidates->isEmpty()) {
            return new BotReply($this->noAccess($command));
        }

        // The laporan per bidang is one for the whole UL: PLTD and PLTG Kolaka give the same one.
        if ($module->isPengusahaan() && $candidates->isNotEmpty() && $candidates->every(fn (Unit $unit): bool => $unit->service_unit_id !== null) && $candidates->unique('service_unit_id')->count() === 1) {
            $candidates = $candidates->take(1);
        }
        if ($candidates->count() > 1) {
            return new BotReply($this->whichUnit($candidates, 'laporan '.($command->project ? 'project ' : '').self::DIVISION_WORDS[$command->division], ' '.Str::lower($period)));
        }

        if (Carbon::create($year, $month, 1, 0, 0, 0, $now->timezone)->gt($now)) {
            return new BotReply("*{$module->label()}*\nPeriode {$period} belum berjalan.");
        }

        /** @var Unit $unit */
        $unit = $candidates->first();
        if (! $this->mayRead($user, $module, $unit, $month, $year)) {
            return new BotReply("*{$module->label()}*\nAkun Anda tidak memiliki akses ke laporan ini untuk {$unit->name}.");
        }

        $place = $module->isPengusahaan() && $unit->serviceUnit !== null ? $unit->serviceUnit->name : $unit->name;

        return new BotReply(
            "*{$module->label()}*\n{$place}, {$period}\n\nSedang disiapkan. Berkas PDF dikirim setelah selesai, biasanya dalam beberapa menit.",
            new BotReport($module->label(), $place, $period, $this->pdfUrl($module, $unit, $month, $year)),
        );
    }

    /**
     * As the report itself decides: its permission and the unit (of a laporan per
     * bidang any unit of the UL), or being one of its signers.
     */
    private function mayRead(User $user, ReportModule $module, Unit $unit, int $month, int $year): bool
    {
        $units = $module->isPengusahaan() && $unit->serviceUnit !== null ? UlReportScope::units($unit->serviceUnit) : collect([$unit]);

        return ($user->hasPermissionTo($module->viewPermission()) && $units->contains(fn (Unit $one): bool => $user->canAccessUnit($one)))
            || (! $module->isPengusahaan() && $this->workflows->isSigner($user, $module, $unit->id, $month, $year));
    }

    private function pdfUrl(ReportModule $module, Unit $unit, int $month, int $year): string
    {
        $period = ['unit_id' => $unit->id, 'month' => $month, 'year' => $year];

        return match ($module) {
            ReportModule::Operasi => route('operasi.laporan.document.pdf', ['report' => $this->operasiReports->all()->keys()->first(), ...$period]),
            ReportModule::OperasiPengusahaan => route('operasi.laporan.pengusahaan.pdf', $period),
            ReportModule::HarPengusahaan => route('har.laporan.pengusahaan.pdf', $period),
            ReportModule::K3Pengusahaan => route('k3.laporan.pengusahaan.pdf', $period),
            default => route("{$module->value}.laporan.document.pdf", $period),
        };
    }

    /**
     * Without a year: the last such month that has begun ("desember" asked in
     * January is last year's). Without a month: the current one, as in the application.
     *
     * @return array{0: int, 1: int}
     */
    private function period(BotCommand $command, Carbon $now): array
    {
        if ($command->month === null) {
            $month = $command->lastMonth ? $now->copy()->startOfMonth()->subMonth() : $now;

            return [(int) $month->month, $command->year ?? (int) $month->year];
        }

        return [$command->month, $command->year ?? ($command->month > $now->month ? $now->year - 1 : $now->year)];
    }

    /**
     * The day and hour of the data asked for: the last whole hour, or the last
     * time it was "jam 14".
     *
     * @return array{0: Carbon, 1: string}
     */
    private function moment(BotCommand $command, Carbon $now): array
    {
        $day = $command->yesterday ? $now->copy()->subDay()->startOfDay() : $now->copy()->startOfDay();
        if ($command->hour === null) {
            return $command->yesterday ? [$day, '24:00'] : BroadcastContext::lastHour($now);
        }

        $moment = $day->copy()->addHours($command->hour);

        return BroadcastContext::lastHour($moment->gt($now) ? $moment->subDay() : $moment);
    }

    /** The one unit a command is about, or the question / refusal to send instead. */
    private function oneUnit(User $user, BotCommand $command, string $typed, bool $needsLogsheet = true): Unit|string
    {
        if ($needsLogsheet && ! $user->hasPermissionTo(PermissionName::OperatorLogsheetView)) {
            return $this->noAccess();
        }

        $units = $this->candidates($user, $command);
        if ($units->isEmpty()) {
            return $this->noAccess($command);
        }

        return $units->count() === 1 ? $units->first() : $this->whichUnit($units, $typed);
    }

    /**
     * @return Collection<int, Unit>|string
     */
    private function someUnits(User $user, BotCommand $command): Collection|string
    {
        if (! $user->hasPermissionTo(PermissionName::OperatorLogsheetView)) {
            return $this->noAccess();
        }

        $units = $this->candidates($user, $command);

        return $units->isEmpty() ? $this->noAccess($command) : $units;
    }

    /**
     * The units meant, of those the account may open; without a name all of them.
     *
     * @return Collection<int, Unit>
     */
    private function candidates(User $user, BotCommand $command, bool $needsAccess = true): Collection
    {
        $visible = $this->visible($user);
        if ($command->units->isEmpty()) {
            return $visible;
        }

        $mine = $command->units->filter(fn (Unit $unit): bool => $visible->contains('id', $unit->id))->values();

        return $mine->isEmpty() && ! $needsAccess ? $command->units : $mine;
    }

    /**
     * @return Collection<int, Unit>
     */
    private function visible(User $user): Collection
    {
        return $this->units->units()->filter(fn (Unit $unit): bool => $user->canAccessUnit($unit))->values();
    }

    /**
     * The divisi whose reports the account may open, as they are typed.
     *
     * @return list<string>
     */
    private function divisions(User $user): array
    {
        return array_values(array_filter(self::DIVISION_WORDS, fn (string $word, string $division): bool => collect(self::REPORTS[$division])
            ->filter()
            ->contains(fn (ReportModule $module): bool => $user->hasPermissionTo($module->viewPermission())), ARRAY_FILTER_USE_BOTH));
    }

    private function reportExample(User $user, string $division, Carbon $now): string
    {
        $unit = $this->visible($user)->first();

        return trim("laporan {$division} ".($unit === null ? '' : $this->units->typed($unit).' ').Str::lower(Indonesian::monthName((int) $now->month)));
    }

    private function noAccess(?BotCommand $command = null): string
    {
        $names = $command === null ? '' : $command->units->pluck('name')->implode(' dan ');

        return "*Tidak dapat dibuka*\nAkun Anda tidak memiliki akses ke data ini".($names === '' ? '' : " untuk {$names}").'.';
    }

    /**
     * @param  Collection<int, Unit>  $units
     */
    private function whichUnit(Collection $units, string $typed, string $after = ''): string
    {
        return "*Unit yang mana?*\nKetik salah satu:\n\n".$units->map(fn (Unit $unit): string => "- {$typed} ".$this->units->typed($unit).$after)->implode("\n");
    }

    private function unknownUnit(User $user, BotCommand $command): string
    {
        $visible = $this->visible($user);
        if ($visible->isEmpty()) {
            return $this->noAccess();
        }

        $similar = $this->units->similar($command->unknown)->filter(fn (Unit $unit): bool => $visible->contains('id', $unit->id));
        $names = ($similar->isEmpty() ? $visible : $similar)->map(fn (Unit $unit): string => '- '.$this->units->typed($unit))->implode("\n");

        return '*Unit "'.implode(' ', $command->unknown)."\" tidak dikenal*\n".($similar->isEmpty() ? 'Nama unit yang dapat diketik:' : 'Mungkin maksudnya:')."\n\n{$names}";
    }

    private function day(Carbon $date): string
    {
        return Indonesian::dayName($date).', '.Indonesian::longDate($date);
    }

    /**
     * @param  list<array<string, mixed>>  $machines
     */
    private static function running(array $machines): int
    {
        return count(array_filter($machines, fn (array $machine): bool => $machine['status'] === MachineStatus::Ops->value));
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
