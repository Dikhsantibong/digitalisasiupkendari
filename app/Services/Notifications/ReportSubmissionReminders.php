<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\ReportModule;
use App\Enums\ReportStatus;
use App\Enums\RoleName;
use App\Enums\UnitType;
use App\Models\ReportWorkflow;
use App\Models\Unit;
use App\Models\User;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ReportWorkflowService;
use App\Services\Reports\UlReportScope;
use App\Support\Indonesian;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Peringatan akhir bulan untuk mengajukan laporan (user, 2026-12-29): on the
 * last date of the month whoever submits a report is told which ones are not
 * diajukan yet — the Koordinator the Laporan Project and the non project
 * report of the bidang (user, 2026-12-30; before that the Staf the latter) —
 * and in the first days of the next month as long as it is still not done. The
 * days come from {@see ReminderSettings}.
 * - panel on every page through {@see self::pendingFor()}
 * - lonceng & push once a day through {@see self::run()}
 */
class ReportSubmissionReminders
{
    /**
     * Who is asked for which reports. Who may submit one is decided by
     * {@see ReportWorkflowService::canSubmit()}; other holders of that
     * permission (Project Leader) approve the report instead.
     *
     * @var array<string, list<ReportModule>>
     */
    private const SUBMITTERS = [
        RoleName::KoordinatorOperasi->value => [ReportModule::Operasi, ReportModule::OperasiPengusahaan],
        RoleName::KoordinatorPemeliharaan->value => [ReportModule::Har, ReportModule::HarPengusahaan],
        RoleName::KoordinatorK3->value => [ReportModule::K3, ReportModule::K3Pengusahaan],
        RoleName::KoordinatorLogistik->value => [ReportModule::Logistik],
        RoleName::KoordinatorPdm->value => [ReportModule::Pdm],
    ];

    public function __construct(
        private readonly ReportWorkflowService $workflows,
        private readonly ReminderSender $sender,
        private readonly ReminderSettings $settings,
    ) {}

    /**
     * The month whose reports are due now (null outside the days of the warning, or switched off).
     */
    public function periodDue(CarbonInterface $now): ?Carbon
    {
        if (! $this->settings->active(ReminderSettings::REPORT)) {
            return null;
        }

        $local = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);

        return match (true) {
            $local->daysInMonth - $local->day <= $this->settings->number(ReminderSettings::REPORT, 'before_end_days') => $local->copy()->startOfMonth(),
            $local->day <= $this->settings->number(ReminderSettings::REPORT, 'grace_days') => $local->copy()->subMonthNoOverflow()->startOfMonth(),
            default => null,
        };
    }

    /**
     * The reports the account still has to submit (null = none, or not the time yet).
     *
     * @return array{
     *     key: string,
     *     phase: 'prepare'|'submit',
     *     period_label: string,
     *     last_day: bool,
     *     title: string,
     *     message: string,
     *     mobile_title: string,
     *     reports: list<array{module: string, base: string, label: string, unit_id: int, unit_name: string, status: string, status_label: string, url: string}>,
     * }|null
     */
    public function pendingFor(User $user, CarbonInterface $now): ?array
    {
        $period = $this->periodDue($now);
        $modules = $period === null ? [] : self::modulesFor($user);
        if ($modules === []) {
            return null;
        }

        $units = Unit::query()->visibleTo($user)->where('is_active', true)->where('type', '!=', UnitType::Up->value)->orderBy('name')->get();
        $workflows = ReportWorkflow::query()
            ->whereIn('module', array_map(fn (ReportModule $module): string => $module->value, $modules))
            ->where('month', $period->month)->where('year', $period->year)
            ->get()->keyBy(fn (ReportWorkflow $workflow): string => $workflow->module->value.'|'.$workflow->unit_id);

        $reports = [];
        foreach ($modules as $module) {
            foreach ($this->reportUnits($module, $units) as $unit) {
                $workflow = $workflows->get($module->value.'|'.$unit->id);
                if (! $this->workflows->canSubmit($user, $module, $unit, $workflow)) {
                    continue;
                }

                [$status, $label] = match (true) {
                    $workflow?->status === ReportStatus::Ditolak => ['ditolak', 'ditolak, perlu diajukan kembali'],
                    $module->hasSavedDocument($unit->id, $period->month, $period->year) => ['draft', 'sudah disimpan, belum diajukan'],
                    default => ['belum', 'belum dibuat'],
                };
                $reports[] = [
                    'module' => $module->value,
                    'base' => $module->base()->value,
                    'label' => $module->label(),
                    'unit_id' => $unit->id,
                    'unit_name' => $unit->name,
                    'status' => $status,
                    'status_label' => $label,
                    'url' => $module->documentUrl($unit->id, $period->month, $period->year),
                ];
            }
        }

        if ($reports === []) {
            return null;
        }

        $today = Carbon::instance($now)->timezone(PresenceRecorder::TIMEZONE);
        $isPrepare = $period->isSameMonth($today) && ! $today->isLastOfMonth();
        $phase = $isPrepare ? 'prepare' : 'submit';
        $panelKey = match (true) {
            $isPrepare => 'panel_siapkan',
            $today->isLastOfMonth() => 'panel_akhir',
            default => 'panel',
        };
        $mobileKey = $isPrepare ? 'panel_hp_siapkan' : 'panel_hp';
        $about = [
            'nama' => $user->name,
            'laporan' => implode(', ', array_unique(array_column($reports, 'label'))),
            'unit' => implode(', ', array_unique(array_column($reports, 'unit_name'))),
            'periode' => Indonesian::monthName($period->month).' '.$period->year,
            'status' => implode(', ', array_unique(array_column($reports, 'status_label'))),
            // The panel counts the reports itself: it leaves out the one whose page is open.
            'jumlah' => '{jumlah}',
        ];
        $text = $this->settings->text(ReminderSettings::REPORT, $panelKey, $about);

        return [
            // One day: a panel closed today is back tomorrow.
            'key' => $today->toDateString(),
            'phase' => $phase,
            'period_label' => $about['periode'],
            'last_day' => $today->isLastOfMonth(),
            'title' => $text['title'],
            'message' => $text['body'],
            'mobile_title' => $this->settings->text(ReminderSettings::REPORT, $mobileKey, $about)['title'],
            'reports' => $reports,
        ];
    }

    /**
     * One lonceng & push per report a day, from the user's digest time.
     */
    public function run(Carbon $now): int
    {
        $local = $now->copy()->timezone(PresenceRecorder::TIMEZONE);
        if (! $this->settings->through(ReminderSettings::REPORT, 'bell') || $this->periodDue($now) === null
            || $local->format('H:i') >= $this->settings->time(ReminderSettings::GENERAL, 'digest_until')) {
            return 0;
        }

        $users = User::query()->withOpenAccess()->where('is_active', true)
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('roles.name', array_keys(self::SUBMITTERS)))
            ->get()
            ->filter(fn (User $user): bool => $local->format('H:i') >= $user->digestTime()
                && $user->wantsNotification(NotificationCategory::Laporan));

        $sent = 0;
        foreach ($users as $user) {
            $pending = $this->pendingFor($user, $now);
            $messageKey = ($pending['phase'] ?? 'submit') === 'prepare' ? 'siapkan' : 'ajukan';

            foreach ($pending['reports'] ?? [] as $report) {
                $sent += $this->sender->send($user, $this->settings->compose(
                    ReminderSettings::REPORT, $messageKey,
                    [
                        'laporan' => $report['label'],
                        'unit' => $report['unit_name'],
                        'periode' => $pending['period_label'],
                        'status' => $report['status_label'],
                        'jumlah' => count($pending['reports']),
                    ],
                    NotificationCategory::Laporan,
                    $report['base'],
                    $report['url'],
                    "laporan-{$messageKey}:{$report['module']}:{$report['unit_id']}:{$pending['key']}",
                    $report['unit_id'],
                )) ? 1 : 0;
            }
        }

        return $sent;
    }

    /**
     * @return list<ReportModule>
     */
    private static function modulesFor(User $user): array
    {
        if (! $user->is_active || $user->isSuperAdmin() || $user->usesPortal() || $user->isReadOnly()) {
            return [];
        }

        return array_merge(...array_values(array_filter(
            self::SUBMITTERS,
            fn (string $role): bool => $user->hasRole($role),
            ARRAY_FILTER_USE_KEY,
        )));
    }

    /**
     * The units the report is filed on: a Laporan Project per unit, a non
     * project report once per UL, on its induk unit.
     *
     * @param  Collection<int, Unit>  $units
     * @return Collection<int, Unit>
     */
    private function reportUnits(ReportModule $module, Collection $units): Collection
    {
        return $module->isPengusahaan()
            ? $units->map(fn (Unit $unit): Unit => UlReportScope::induk($unit))->unique('id')->values()
            : $units;
    }
}
