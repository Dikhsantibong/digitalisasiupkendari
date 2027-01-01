<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ListsByMonth;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Machine;
use App\Models\OperatorMutasi;
use App\Models\Unit;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Notifications\EventNotifier;
use App\Services\Operator\AttendanceRoster;
use App\Services\Operator\MutasiAbnormalFindings;
use App\Services\Operator\MutasiFlmFindings;
use App\Services\Operator\MutasiMachineStatus;
use App\Services\Operator\MutasiPatrolFindings;
use App\Services\Operator\MutasiStartStop;
use App\Services\Reports\SignatureQrService;
use App\Support\Indonesian;
use App\Support\JadwalPdf;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lembar Mutasi Operator (logbook mutasi harian): the shift handover sheet of a
 * unit, one per date + shift. The handing-over regu records fuel & lube levels
 * per machine, the fuel tank level, equipment, feeder / start-stop events
 * and machine faults, then signs ("Serahkan"); the receiving regu signs
 * ("Terima"), which locks the sheet. New sheets start from the unit's active
 * machines and the previous sheet (tank, equipment and machine status).
 */
class MutasiController extends Controller
{
    use ListsByMonth;

    private const TIMEZONE = 'Asia/Makassar';

    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MutasiStartStop $startStop,
        private readonly MutasiMachineStatus $machineStatus,
        private readonly MutasiPatrolFindings $patrolFindings,
        private readonly MutasiFlmFindings $flmFindings,
        private readonly MutasiAbnormalFindings $abnormalFindings,
        private readonly EventNotifier $notifier,
        private readonly SignatureQrService $signatureQr,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorMutasiView), 403);

        [$units, $unit] = $this->resolveUnit($request);
        $reviewMode = $this->reviews($user);
        [$tanggal, $shift] = $this->resolveSlotForMode($request, $unit, $reviewMode);
        $listedMonth = $this->listedMonth($request, 'tanggal', 'shift', 'form');

        $mutasi = OperatorMutasi::query()->where('unit_id', $unit->id)->whereDate('tanggal', $tanggal)->where('shift', $shift)->first();
        $employee = $this->employeeOf($user, $unit) ?? $user->employee;
        $canWrite = $this->writes($user, $unit);
        $isOwnHandover = $mutasi !== null
            && ! $user->hasPermissionTo(PermissionName::OperatorAbsensiWrite)
            && ! empty($employee?->regu)
            && $mutasi->regu_penyerah === $employee->regu;

        $pendingReceive = $canWrite
            ? OperatorMutasi::query()
                ->where('unit_id', $unit->id)
                ->whereNotNull('diserahkan_at')
                ->whereNull('diterima_at')
                ->when(
                    ! $user->hasPermissionTo(PermissionName::OperatorAbsensiWrite) && ! empty($employee?->regu),
                    fn ($q) => $q->where(fn ($sub) => $sub->whereNull('regu_penyerah')->orWhere('regu_penyerah', '!=', $employee->regu)),
                )
                ->orderBy('diserahkan_at')
                ->get()
                ->map(fn (OperatorMutasi $m): array => [
                    'id' => $m->id,
                    'tanggal' => $m->tanggal->toDateString(),
                    'shift' => $m->shift,
                    'regu_penyerah' => $m->regu_penyerah,
                    'penyerah_nama' => $m->penyerah_nama,
                    'penyerah_mewakili' => $m->mewakiliNote('penyerah'),
                    'diserahkan_at' => $m->diserahkan_at?->toIso8601String(),
                ])
                ->values()
                ->all()
            : [];

        $logsheetStatus = $this->machineStatus->forShift($unit->id, $tanggal, $shift);

        $riwayatRecords = OperatorMutasi::query()
            ->where('unit_id', $unit->id)
            ->orderByDesc('tanggal')
            ->orderByRaw("CASE shift WHEN 'malam' THEN 3 WHEN 'sore' THEN 2 WHEN 'pagi' THEN 1 ELSE 0 END DESC")
            ->orderByDesc('id')
            ->limit($reviewMode ? 60 : 12)
            ->get();

        $riwayat = $riwayatRecords
            ->map(function (OperatorMutasi $m): array {
                $mesinRows = is_array($m->mesin) ? $m->mesin : [];
                $mesinOps = collect($mesinRows)
                    ->filter(fn (array $row): bool => OperatorMutasi::normalizeStatusMesin($row['status'] ?? null) === 'OPS')
                    ->count();

                return [
                    'id' => $m->id,
                    'tanggal' => $m->tanggal->toDateString(),
                    'shift' => $m->shift,
                    'regu_penyerah' => $m->regu_penyerah,
                    'regu_penerima' => $m->regu_penerima,
                    'penyerah_nama' => $m->penyerah_nama,
                    'penyerah_mewakili' => $m->mewakiliNote('penyerah'),
                    'penerima_nama' => $m->penerima_nama,
                    'penerima_mewakili' => $m->mewakiliNote('penerima'),
                    'diserahkan_at' => $m->diserahkan_at?->toIso8601String(),
                    'diterima_at' => $m->diterima_at?->toIso8601String(),
                    'mesin_ops' => $mesinOps,
                    'mesin_total' => count($mesinRows),
                    'kejadian_count' => is_array($m->kejadian) ? count($m->kejadian) : 0,
                    'has_gangguan' => trim((string) ($m->gangguan_mesin ?? '')) !== '',
                    'has_catatan' => trim((string) ($m->catatan ?? '')) !== '',
                    'status' => $this->status($m),
                ];
            })
            ->values();

        $dayRecords = OperatorMutasi::query()
            ->where('unit_id', $unit->id)
            ->whereDate('tanggal', $tanggal)
            ->get()
            ->keyBy('shift');

        $dayShifts = [];
        foreach (array_keys(OperatorMutasi::SHIFTS) as $shiftKey) {
            /** @var OperatorMutasi|null $shiftRecord */
            $shiftRecord = $dayRecords->get($shiftKey);
            $dayShifts[$shiftKey] = $shiftRecord !== null ? $this->status($shiftRecord) : 'baru';
        }

        $reviewStats = [
            'total' => $riwayat->count(),
            'diterima' => $riwayat->where('status', 'diterima')->count(),
            'diserahkan' => $riwayat->where('status', 'diserahkan')->count(),
            'draft' => $riwayat->where('status', 'draft')->count(),
        ];

        return Inertia::render('operator/mutasi/index', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'filters' => ['unit_id' => $unit->id, 'tanggal' => $tanggal, 'shift' => $shift],
            // The shift running now (WITA): the phone picker marks it and offers a way back to it (user, 2026-12-22).
            'current_slot' => array_combine(['tanggal', 'shift'], $this->currentSlot()),
            'options' => [
                'units' => $units->map(fn (Unit $u): array => ['id' => $u->id, 'name' => $u->name])->values()->all(),
                'shifts' => collect(OperatorMutasi::SHIFTS)->map(fn (string $jam, string $key): array => ['value' => $key, 'label' => ucfirst($key), 'jam' => $jam])->values()->all(),
                'regu' => AttendanceRoster::REGU,
                'pelumas' => OperatorMutasi::PELUMAS,
                'status_mesin' => OperatorMutasi::STATUS_MESIN,
            ],
            'mutasi' => $mutasi ? $this->present($mutasi, $logsheetStatus) : $this->draft($unit, $tanggal, $shift, $logsheetStatus),
            // Start / stop of the machines in this shift, read from Start Stop Engine (user, 2026-11-24).
            'start_stop' => $this->startStop->events($unit->id, $tanggal, $shift),
            // Status mesin of the Logsheet Operator at the end of this shift, machine id => OPS / RSH / FO / MO / PO / MB
            // (user, 2026-12-02); the sheet's status mesin follows it and is locked for those machines (2026-12-11).
            'logsheet_status' => (object) $logsheetStatus,
            // Abnormal (TN / T) Patrol Check Mesin findings of this shift, handed over.
            'patrol_findings' => $this->patrolFindings->findings($unit->id, $tanggal, $shift),
            // Monitoring FLM findings synchronized to this shift window.
            'flm_findings' => $this->flmFindings->findings($unit->id, $tanggal, $shift),
            // Laporan Kondisi Abnormal & Gangguan synchronized to this shift window.
            'abnormal_findings' => $this->abnormalFindings->findings($unit->id, $tanggal, $shift),
            'riwayat' => $riwayat->all(),
            'day_shifts' => $dayShifts,
            'review_stats' => $reviewStats,
            'review_mode' => $reviewMode,
            // The desktop first shows the month's list, a row opens its sheet (user, 2026-12-23).
            'month_list' => $listedMonth === null ? null : ['bulan' => $listedMonth, 'rows' => $this->monthRows($unit, $listedMonth)],
            'pending_receive' => $pendingReceive,
            'me' => [
                'nama' => $employee?->name ?? $user->name,
                'regu' => $employee?->regu,
                // Not the Leader Shift: the page notes the handover / receipt is done on its behalf (user, 2026-12-21).
                'is_shift_leader' => (bool) $employee?->is_shift_leader,
                'signature_url' => $employee?->signatureUrl(),
                'has_signature' => ! empty($employee?->signature_path),
            ],
            'can_write' => $canWrite && ! $mutasi?->isReceived(),
            'can_create' => $canWrite,
            'can_receive' => $canWrite && $mutasi !== null && $mutasi->diserahkan_at !== null && ! $mutasi->isReceived() && ! $isOwnHandover,
            // Kept for the page; always false since every operator writes (user, 2026-12-21).
            'leader_only' => $user->hasPermissionTo(PermissionName::OperatorMutasiWrite) && ! $canWrite,
        ]);
    }

    /**
     * Save the sheet; with `serahkan` + `paraf` the handing-over regu also signs it.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $unit = Unit::query()->findOrFail($request->integer('unit_id'));
        abort_unless($user->canAccessUnit($unit) && $this->writes($user, $unit), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', Rule::in(array_keys(OperatorMutasi::SHIFTS))],
            'mesin' => ['present', 'array', 'max:40'],
            'mesin.*.machine_id' => ['nullable', 'integer'],
            'mesin.*.nama' => ['required', 'string', 'max:100'],
            // Level tangki bahan bakar in cm and tambah pelumas in liters — numbers only, no ✓ (user, 2026-11-24).
            'mesin.*.level_bbm' => ['nullable', 'numeric', 'min:0'],
            'mesin.*.tambah_pelumas' => ['nullable', 'numeric', 'min:0'],
            // Kept as sent: the former "tambah bahan bakar" of older sheets.
            'mesin.*.tambah_bbm' => ['nullable', 'string', 'max:30'],
            'mesin.*.pelumas' => ['nullable', Rule::in(OperatorMutasi::PELUMAS)],
            // Logsheet codes; the former operasi / standby / gangguan are still accepted and mapped (user, 2026-12-11).
            'mesin.*.status' => ['nullable', Rule::in([...OperatorMutasi::STATUS_MESIN, ...array_keys(OperatorMutasi::LEGACY_STATUS_MESIN)])],
            'tangki' => ['present', 'array', 'max:10'],
            'tangki.*.nama' => ['nullable', 'string', 'max:50'],
            'tangki.*.level_cm' => ['nullable', 'string', 'max:20'],
            'peralatan' => ['present', 'array', 'max:20'],
            'peralatan.*.nama' => ['nullable', 'string', 'max:100'],
            'peralatan.*.ada' => ['boolean'],
            'peralatan.*.jumlah' => ['nullable', 'integer', 'min:0', 'max:999'],
            'kejadian' => ['present', 'array', 'max:60'],
            'kejadian.*.jam' => ['nullable', 'date_format:H:i'],
            'kejadian.*.uraian' => ['nullable', 'string', 'max:1000'],
            'gangguan_mesin' => ['nullable', 'string', 'max:3000'],
            'catatan' => ['nullable', 'string', 'max:3000'],
            'catatan_meeting_shift' => ['nullable', 'string', 'max:3000'],
            'regu_penyerah' => ['nullable', Rule::in(AttendanceRoster::REGU)],
            'penyerah_nama' => ['nullable', 'string', 'max:150'],
            'serahkan' => ['nullable', 'boolean'],
            'paraf' => ['nullable', 'string', 'starts_with:data:image/png;base64,', 'max:2100000'],
        ], [
            'mesin.*.nama.required' => 'Nama mesin wajib diisi.',
            'kejadian.*.jam.date_format' => 'Format jam kejadian harus JJ:MM.',
        ]);

        $mutasi = OperatorMutasi::query()->where('unit_id', $unit->id)->whereDate('tanggal', $validated['tanggal'])->where('shift', $validated['shift'])->first()
            ?? new OperatorMutasi(['unit_id' => $unit->id, 'tanggal' => $validated['tanggal'], 'shift' => $validated['shift']]);

        if ($mutasi->isReceived()) {
            throw ValidationException::withMessages(['shift' => 'Lembar mutasi ini sudah diterima regu berikutnya dan terkunci.']);
        }

        $serahkan = $request->boolean('serahkan');
        $employee = $this->employeeOf($user, $unit) ?? $user->employee;
        $reguPenyerah = $validated['regu_penyerah'] ?? $employee?->regu;
        $penyerahNama = $this->text($validated['penyerah_nama'] ?? null) ?? ($employee?->name ?? $user->name);

        if ($serahkan && empty($reguPenyerah)) {
            throw ValidationException::withMessages(['regu_penyerah' => 'Pilih regu penyerah.']);
        }

        // Status mesin synchronized with the Logsheet Operator of this shift (user, 2026-12-11).
        $logsheetStatus = $this->machineStatus->forShift($unit->id, $validated['tanggal'], $validated['shift']);

        $mutasi->fill([
            'mesin' => MutasiMachineStatus::sync(collect($validated['mesin'])->map(fn (array $m): array => [
                'machine_id' => isset($m['machine_id']) ? (int) $m['machine_id'] : null,
                'nama' => trim($m['nama']),
                'level_bbm' => $this->text($m['level_bbm'] ?? null),
                'tambah_bbm' => $this->text($m['tambah_bbm'] ?? null),
                'tambah_pelumas' => $this->text($m['tambah_pelumas'] ?? null),
                'pelumas' => $m['pelumas'] ?? null,
                'status' => $m['status'] ?? null,
            ])->values()->all(), $logsheetStatus),
            'tangki' => collect($validated['tangki'])
                ->map(fn (array $t): array => ['nama' => $this->text($t['nama'] ?? null), 'level_cm' => $this->text($t['level_cm'] ?? null)])
                ->filter(fn (array $t): bool => $t['nama'] !== null || $t['level_cm'] !== null)->values()->all(),
            'peralatan' => collect($validated['peralatan'])
                ->map(fn (array $p): array => ['nama' => $this->text($p['nama'] ?? null), 'ada' => (bool) ($p['ada'] ?? false), 'jumlah' => isset($p['jumlah']) ? (int) $p['jumlah'] : null])
                ->filter(fn (array $p): bool => $p['nama'] !== null)->values()->all(),
            'kejadian' => collect($validated['kejadian'])
                ->map(fn (array $k): array => ['jam' => $k['jam'] ?? null, 'uraian' => trim((string) ($k['uraian'] ?? ''))])
                ->filter(fn (array $k): bool => $k['uraian'] !== '')->values()->all(),
            'gangguan_mesin' => $this->text($validated['gangguan_mesin'] ?? null),
            'catatan' => $this->text($validated['catatan'] ?? null),
            'catatan_meeting_shift' => $this->text($validated['catatan_meeting_shift'] ?? null),
            'regu_penyerah' => $reguPenyerah,
            'penyerah_nama' => $penyerahNama,
            'input_by' => $user->id,
        ]);

        if ($serahkan) {
            $mutasi->diserahkan_at = now();
            // Not the regu's Leader Shift: record whom they hand over for (user, 2026-12-21).
            $mutasi->penyerah_mewakili = OperatorMutasi::standInFor($employee, $unit->id, $reguPenyerah);
        }

        $mutasi->save();

        if ($serahkan) {
            $this->notifier->mutasiHandedOver($mutasi, $user);
        }

        $label = $this->label($mutasi);
        $this->activityLogger->log(ActivityEvent::Updated, ($serahkan ? 'Menyerahkan' : 'Menyimpan')." Lembar Mutasi Operator {$unit->name} {$label}", $mutasi, unit: $unit->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => $serahkan ? 'Lembar mutasi diserahkan. Pemberitahuan dikirim ke regu penerima.' : 'Lembar mutasi disimpan.']);

        return $this->backTo($mutasi);
    }

    /**
     * The receiving regu accepts the handover; signature is pulled automatically
     * from the user's employee profile and the sheet is then locked.
     */
    public function terima(Request $request, OperatorMutasi $mutasi): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessUnit($mutasi->unit_id) && $this->writes($user, $mutasi->unit), 403);

        $validated = $request->validate([
            'regu_penerima' => ['nullable', Rule::in(AttendanceRoster::REGU)],
            'penerima_nama' => ['nullable', 'string', 'max:150'],
            'paraf' => ['nullable', 'string', 'starts_with:data:image/png;base64,', 'max:2100000'],
        ]);

        $employee = $this->employeeOf($user, $mutasi->unit) ?? $user->employee;
        $reguPenerima = $validated['regu_penerima'] ?? $employee?->regu;

        if ($mutasi->diserahkan_at === null) {
            throw ValidationException::withMessages(['regu_penerima' => 'Lembar mutasi belum diserahkan oleh regu penyerah.']);
        }
        if ($mutasi->isReceived()) {
            throw ValidationException::withMessages(['regu_penerima' => 'Lembar mutasi ini sudah diterima.']);
        }
        if (empty($reguPenerima)) {
            throw ValidationException::withMessages(['regu_penerima' => 'Pilih regu penerima.']);
        }
        if ($reguPenerima === $mutasi->regu_penyerah) {
            throw ValidationException::withMessages(['regu_penerima' => 'Regu penerima harus berbeda dengan regu penyerah.']);
        }

        $mutasi->fill([
            'regu_penerima' => $reguPenerima,
            'penerima_nama' => $this->text($validated['penerima_nama'] ?? null) ?? ($employee?->name ?? $user->name),
            // Not the regu's Leader Shift: record whom they receive for (user, 2026-12-21).
            'penerima_mewakili' => OperatorMutasi::standInFor($employee, $mutasi->unit_id, $reguPenerima),
            'diterima_at' => now(),
        ])->save();

        $this->notifier->mutasiAccepted($mutasi, $user);

        $this->activityLogger->log(ActivityEvent::Updated, 'Menerima Lembar Mutasi Operator '.$this->label($mutasi), $mutasi, unit: $mutasi->unit_id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tugas diterima. Lembar mutasi terkunci.']);

        return $request->boolean('from_inbox') ? back() : $this->backTo($mutasi);
    }

    public function preview(Request $request, OperatorMutasi $mutasi): Response
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorMutasiView), 403);
        abort_unless($user->canAccessUnit($mutasi->unit_id), 403);

        $data = $this->pdfViewData($mutasi);
        /** @var Unit $unit */
        $unit = $data['unit'];

        return Inertia::render('operator/mutasi/preview', [
            'unit' => ['id' => $unit->id, 'name' => $unit->name],
            'mutasi' => [
                'id' => $mutasi->id,
                'tanggal' => $mutasi->tanggal->toDateString(),
                'shift' => $mutasi->shift,
                'shift_label' => ucfirst($mutasi->shift),
                'hari_tanggal' => $data['hariTanggal'],
                'status' => $this->status($mutasi),
                'regu_penyerah' => $mutasi->regu_penyerah,
                'regu_penerima' => $mutasi->regu_penerima,
            ],
            'html' => view('operator.mutasi-pdf', $data)->render(),
            'pdf_url' => route('operator.mutasi.pdf', $mutasi->id, false),
            'download_url' => route('operator.mutasi.pdf', ['mutasi' => $mutasi->id, 'download' => 1], false),
            'back_url' => route('operator.mutasi.index', [
                'unit_id' => $mutasi->unit_id,
                'tanggal' => $mutasi->tanggal->toDateString(),
                'shift' => $mutasi->shift,
                'form' => 1,
            ], false),
        ]);
    }

    public function pdf(Request $request, OperatorMutasi $mutasi): HttpResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorMutasiView), 403);
        abort_unless($user->canAccessUnit($mutasi->unit_id), 403);

        $data = $this->pdfViewData($mutasi);
        /** @var Unit $unit */
        $unit = $data['unit'];
        $tanggal = Carbon::parse($mutasi->tanggal->toDateString());

        $pdf = Pdf::loadView('operator.mutasi-pdf', $data)->setPaper('a4', 'portrait');

        $filename = sprintf('Mutasi_Operator_%s_%s_%s.pdf', str_replace(' ', '_', $unit->name), $tanggal->format('Ymd'), $mutasi->shift);

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="'.$filename.'"',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function pdfViewData(OperatorMutasi $mutasi): array
    {
        $unit = Unit::query()->findOrFail($mutasi->unit_id);
        $tanggal = Carbon::parse($mutasi->tanggal->toDateString());
        $signerPenyerah = $this->signatureMark($mutasi, 'penyerah');
        $signerPenerima = $this->signatureMark($mutasi, 'penerima');
        $logsheetStatus = $this->machineStatus->forShift($unit->id, $mutasi->tanggal->toDateString(), $mutasi->shift);

        return [
            'unit' => $unit,
            'mutasi' => $mutasi,
            'shifts' => OperatorMutasi::SHIFTS,
            'hariTanggal' => Indonesian::dayName($tanggal).', '.Indonesian::longDate($tanggal),
            'signerPenyerah' => $signerPenyerah,
            'signerPenerima' => $signerPenerima,
            'parafPenyerah' => $signerPenyerah['qr'],
            'parafPenerima' => $signerPenerima['qr'],
            'startStop' => $this->startStop->events($unit->id, $mutasi->tanggal->toDateString(), $mutasi->shift),
            'logsheetStatus' => $logsheetStatus,
            // A received (locked) sheet prints what was handed over; an open one follows the logsheet.
            'mesinRows' => MutasiMachineStatus::sync($mutasi->mesin ?? [], $mutasi->isReceived() ? [] : $logsheetStatus),
            'patrolFindings' => $this->patrolFindings->findings($unit->id, $mutasi->tanggal->toDateString(), $mutasi->shift),
            'flmFindings' => $this->flmFindings->findings($unit->id, $mutasi->tanggal->toDateString(), $mutasi->shift),
            'abnormalFindings' => $this->abnormalFindings->findings($unit->id, $mutasi->tanggal->toDateString(), $mutasi->shift),
            ...JadwalPdf::logos(),
        ];
    }

    /**
     * A new sheet: the unit's active machines, with tank, equipment and machine
     * status carried over from the previous sheet.
     *
     * @param  array<int, array{code: string, label: string, note: string|null}>  $logsheetStatus
     * @return array<string, mixed>
     */
    private function draft(Unit $unit, string $tanggal, string $shift, array $logsheetStatus): array
    {
        $previous = OperatorMutasi::query()->where('unit_id', $unit->id)
            ->where(fn ($q) => $q->whereDate('tanggal', '<', $tanggal)->orWhere(fn ($q) => $q->whereDate('tanggal', $tanggal)->where('shift', '!=', $shift)))
            ->orderByDesc('tanggal')->orderByDesc('id')->first();
        $previousMesin = collect($previous?->mesin ?? [])->keyBy(fn (array $m): string => (string) ($m['machine_id'] ?? $m['nama']));

        // A new sheet takes the logsheet's status mesin of this shift, else the previous sheet's.
        $mesin = Machine::query()->where('unit_id', $unit->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Machine $machine): array => [
                'machine_id' => $machine->id,
                'nama' => Str::upper($machine->name),
                'level_bbm' => null,
                'tambah_bbm' => null,
                'tambah_pelumas' => null,
                'pelumas' => null,
                'status' => $previousMesin->get((string) $machine->id)['status'] ?? null,
            ])->values()->all();
        $mesin = MutasiMachineStatus::sync($mesin, $logsheetStatus);

        return [
            'id' => null,
            'tanggal' => $tanggal,
            'shift' => $shift,
            'mesin' => $mesin,
            'tangki' => collect($previous?->tangki ?? [['nama' => '1', 'level_cm' => null]])->map(fn (array $t): array => ['nama' => $t['nama'], 'level_cm' => null])->values()->all(),
            'peralatan' => collect($previous?->peralatan ?? [['nama' => 'Radio HT'], ['nama' => 'Senter']])->map(fn (array $p): array => ['nama' => $p['nama'], 'ada' => false, 'jumlah' => null])->values()->all(),
            'kejadian' => [],
            'gangguan_mesin' => $previous?->gangguan_mesin,
            'catatan' => null,
            'catatan_meeting_shift' => null,
            'regu_penyerah' => null,
            'penyerah_nama' => null,
            'paraf_penyerah_url' => null,
            'verify_penyerah_url' => null,
            'diserahkan_at' => null,
            'regu_penerima' => null,
            'penerima_nama' => null,
            'paraf_penerima_url' => null,
            'verify_penerima_url' => null,
            'diterima_at' => null,
            'status' => 'baru',
            'carried_from' => $previous ? $this->label($previous) : null,
        ];
    }

    /**
     * @param  array<int, array{code: string, label: string, note: string|null}>  $logsheetStatus
     * @return array<string, mixed>
     */
    private function present(OperatorMutasi $mutasi, array $logsheetStatus = []): array
    {
        $penyerahSig = $this->signatureMark($mutasi, 'penyerah');
        $penerimaSig = $this->signatureMark($mutasi, 'penerima');

        return [
            'id' => $mutasi->id,
            'tanggal' => $mutasi->tanggal->toDateString(),
            'shift' => $mutasi->shift,
            // Open sheets follow the logsheet's status mesin; a received one keeps what was handed over.
            'mesin' => MutasiMachineStatus::sync($mutasi->mesin ?? [], $mutasi->isReceived() ? [] : $logsheetStatus),
            'tangki' => $mutasi->tangki,
            'peralatan' => $mutasi->peralatan,
            'kejadian' => $mutasi->kejadian,
            'gangguan_mesin' => $mutasi->gangguan_mesin,
            'catatan' => $mutasi->catatan,
            'catatan_meeting_shift' => $mutasi->catatan_meeting_shift,
            'regu_penyerah' => $mutasi->regu_penyerah,
            'penyerah_nama' => $mutasi->penyerah_nama,
            'penyerah_mewakili' => $mutasi->mewakiliNote('penyerah'),
            'paraf_penyerah_url' => $penyerahSig['qr'],
            'verify_penyerah_url' => $penyerahSig['verify_url'],
            'diserahkan_at' => $mutasi->diserahkan_at?->toIso8601String(),
            'regu_penerima' => $mutasi->regu_penerima,
            'penerima_nama' => $mutasi->penerima_nama,
            'penerima_mewakili' => $mutasi->mewakiliNote('penerima'),
            'paraf_penerima_url' => $penerimaSig['qr'],
            'verify_penerima_url' => $penerimaSig['verify_url'],
            'diterima_at' => $mutasi->diterima_at?->toIso8601String(),
            'status' => $this->status($mutasi),
            'carried_from' => null,
        ];
    }

    /**
     * Build a verifiable QR barcode signature mark for penyerah or penerima,
     * matching the verified QR mechanism of project & division reports.
     *
     * @return array{mode: string, qr: ?string, verify_url: ?string, signed_at: ?string, position: string}
     */
    private function signatureMark(OperatorMutasi $mutasi, string $role): array
    {
        $isPenerima = $role === 'penerima';
        $signedAt = $isPenerima ? $mutasi->diterima_at : $mutasi->diserahkan_at;
        $position = $isPenerima ? 'Regu Penerima' : 'Regu Penyerah';

        if ($signedAt === null) {
            return [
                'mode' => 'qr',
                'qr' => null,
                'verify_url' => null,
                'signed_at' => null,
                'position' => $position,
            ];
        }

        $verifyUrl = $this->signatureQr->verifyUrlForMutasi($mutasi, $role);

        return [
            'mode' => 'qr',
            'qr' => $this->signatureQr->pngDataUri($verifyUrl),
            'verify_url' => $verifyUrl,
            'signed_at' => $signedAt->toIso8601String(),
            'position' => $position,
        ];
    }

    private function status(OperatorMutasi $mutasi): string
    {
        return match (true) {
            $mutasi->isReceived() => 'diterima',
            $mutasi->diserahkan_at !== null => 'diserahkan',
            default => 'draft',
        };
    }

    /**
     * Every shift of the month up to the one running now, newest first, with
     * the handover of its sheet ("baru" = no sheet).
     *
     * @return list<array{tanggal: string, label: string, shift: string, jam: string, status: string, penyerah: array<string, string|null>, penerima: array<string, string|null>, gangguan: string|null, catatan: string|null}>
     */
    private function monthRows(Unit $unit, string $bulan): array
    {
        $start = Carbon::parse($bulan.'-01');
        $end = $start->copy()->endOfMonth();
        [$currentDate, $currentShift] = $this->currentSlot();
        $order = array_keys(OperatorMutasi::SHIFTS);
        $sheets = OperatorMutasi::query()->where('unit_id', $unit->id)
            ->whereDate('tanggal', '>=', $start->toDateString())->whereDate('tanggal', '<=', $end->toDateString())
            ->get()->keyBy(fn (OperatorMutasi $m): string => $m->tanggal->toDateString().'|'.$m->shift);
        $signer = fn (?OperatorMutasi $m, string $side): array => [
            'regu' => $m?->{"regu_{$side}"},
            'nama' => $m?->{"{$side}_nama"},
            'at' => ($side === 'penyerah' ? $m?->diserahkan_at : $m?->diterima_at)?->timezone(self::TIMEZONE)->format('d/m H:i'),
        ];

        $rows = [];
        for ($day = $end->copy(); $day->gte($start); $day->subDay()) {
            $tanggal = $day->toDateString();
            foreach (array_reverse($order) as $shift) {
                /** @var OperatorMutasi|null $sheet */
                $sheet = $sheets->get($tanggal.'|'.$shift);
                $upcoming = $tanggal > $currentDate || ($tanggal === $currentDate && array_search($shift, $order, true) > array_search($currentShift, $order, true));
                if ($sheet === null && $upcoming) {
                    continue;
                }

                $rows[] = [
                    'tanggal' => $tanggal,
                    'label' => Indonesian::dayName($day).', '.$day->format('d/m/Y'),
                    'shift' => $shift,
                    'jam' => OperatorMutasi::SHIFTS[$shift],
                    'status' => $sheet === null ? 'baru' : $this->status($sheet),
                    'penyerah' => $signer($sheet, 'penyerah'),
                    'penerima' => $signer($sheet, 'penerima'),
                    'gangguan' => $this->text($sheet?->gangguan_mesin),
                    'catatan' => $this->text($sheet?->catatan),
                ];
            }
        }

        return $rows;
    }

    /**
     * Date + shift for the request; reviewers opening without explicit date/shift
     * land on the latest saved sheet of the unit so review starts from real data.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveSlotForMode(Request $request, Unit $unit, bool $reviewMode): array
    {
        if ($reviewMode && ! $request->filled('tanggal') && ! $request->filled('shift')) {
            $latest = OperatorMutasi::query()
                ->where('unit_id', $unit->id)
                ->orderByDesc('tanggal')
                ->orderByRaw("CASE shift WHEN 'malam' THEN 3 WHEN 'sore' THEN 2 WHEN 'pagi' THEN 1 ELSE 0 END DESC")
                ->orderByDesc('id')
                ->first();

            if ($latest !== null) {
                return [$latest->tanggal->toDateString(), $latest->shift];
            }
        }

        return $this->resolveSlot($request);
    }

    /**
     * Date + shift of the request, defaulting to the shift running now (WITA);
     * before 08:00 the night shift still belongs to yesterday.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveSlot(Request $request): array
    {
        [$currentDate, $currentShift] = $this->currentSlot();

        $tanggal = $request->filled('tanggal') ? Carbon::parse($request->string('tanggal')->toString())->toDateString() : $currentDate;
        $shift = in_array($request->string('shift')->toString(), array_keys(OperatorMutasi::SHIFTS), true) ? $request->string('shift')->toString() : $currentShift;

        return [$tanggal, $shift];
    }

    /**
     * The shift running now (WITA); before 08:00 the night shift still belongs
     * to yesterday.
     *
     * @return array{0: string, 1: string}
     */
    private function currentSlot(): array
    {
        $now = Carbon::now(self::TIMEZONE);
        $shift = match (true) {
            $now->hour >= 8 && $now->hour < 16 => 'pagi',
            $now->hour >= 16 && $now->hour < 22 => 'sore',
            default => 'malam',
        };

        return [($now->hour < 8 ? $now->copy()->subDay() : $now)->toDateString(), $shift];
    }

    /**
     * @return array{0: Collection<int, Unit>, 1: Unit}
     */
    private function resolveUnit(Request $request): array
    {
        $user = $request->user();
        $units = Unit::query()->visibleTo($user)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        abort_if($units->isEmpty(), 403, 'Anda belum ditugaskan pada unit manapun.');

        $unit = $units->firstWhere('id', $request->integer('unit_id')) ?? $units->first();
        abort_unless($user->canAccessUnit($unit), 403);

        return [$units, $unit];
    }

    /**
     * Every operator of the unit fills, hands over and receives the sheet
     * (user, 2026-12-21 — before, only the Leader Shift did): operator.mutasi.write
     * is enough; the unit check is done by the caller and the regu rules
     * (penerima ≠ penyerah, locked once received) still apply.
     */
    private function writes(User $user, Unit $unit): bool
    {
        return $user->hasPermissionTo(PermissionName::OperatorMutasiWrite);
    }

    /**
     * Review layout (user, 2026-12-11): Super Admin, Koordinator Operasi, TL
     * Operasi, TL Ophar and view-only roles open Lembar Mutasi in a compact
     * master-detail review layout focused on reading & browsing history.
     */
    private function reviews(User $user): bool
    {
        return $user->isSuperAdmin()
            || ! $user->hasPermissionTo(PermissionName::OperatorMutasiWrite);
    }

    private function employeeOf(User $user, Unit $unit): ?Employee
    {
        $staffNumber = trim((string) ($user->employee_id ?? ''));

        return Employee::query()
            ->where('unit_id', $unit->id)
            ->where(function ($query) use ($user, $staffNumber): void {
                $query->where('user_id', $user->id);
                if ($staffNumber !== '') {
                    $query->orWhere('nip', $staffNumber);
                }
            })
            ->orderByDesc('is_active')
            ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$user->id])
            ->orderByDesc('is_shift_leader')
            ->orderByDesc('id')
            ->first();
    }

    private function backTo(OperatorMutasi $mutasi): RedirectResponse
    {
        return redirect()->route('operator.mutasi.index', [
            'unit_id' => $mutasi->unit_id, 'tanggal' => $mutasi->tanggal->toDateString(), 'shift' => $mutasi->shift,
        ]);
    }

    private function label(OperatorMutasi $mutasi): string
    {
        return $mutasi->tanggal->format('d/m/Y').' shift '.$mutasi->shift;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
