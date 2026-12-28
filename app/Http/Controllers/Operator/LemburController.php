<?php

namespace App\Http\Controllers\Operator;

use App\Enums\ActivityEvent;
use App\Enums\OvertimeDayType;
use App\Enums\OvertimeOrderStatus;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\RendersReportPdf;
use App\Http\Controllers\Controller;
use App\Models\OvertimeOrder;
use App\Models\OvertimeOrderStep;
use App\Services\ActivityLogger;
use App\Services\Notifications\EventNotifier;
use App\Services\Operator\AttendanceRequestService;
use App\Services\Operator\OvertimeOrderService;
use App\Services\Operator\PresenceRecorder;
use App\Services\Reports\ReportSignatories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Form lembur (SPKL) of the Pengajuan Absensi page (user, 2026-12-28): made by
 * an employee on the Jadwal Shift for themself and / or colleagues, signed in
 * turn by the Koordinator, the Team Leader (once the hasil pekerjaan is
 * written) and the Manager UL. Every rule is in {@see OvertimeOrderService}.
 */
class LemburController extends Controller
{
    use RendersReportPdf;

    public function __construct(
        private readonly OvertimeOrderService $overtime,
        private readonly ActivityLogger $activityLogger,
        private readonly EventNotifier $events,
    ) {}

    public function store(Request $request, PresenceRecorder $presence, AttendanceRequestService $attendance): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasPermissionTo(PermissionName::OperatorPresensi), 403);

        $maker = $presence->employeeOf($user);
        abort_if($maker === null || $maker->unit === null, 403, 'Akun Anda belum terhubung ke data pegawai.');
        $unit = $maker->unit;
        abort_unless($user->canAccessUnit($unit) && $attendance->onRoster($unit, $maker), 403, 'Anda tidak terdaftar di jadwal shift unit ini.');

        $validated = $request->validate([
            'day_type' => ['required', Rule::enum(OvertimeDayType::class)],
            'employee_ids' => ['required', 'array', 'min:1', 'max:'.OvertimeOrderService::MAX_EMPLOYEES],
            'employee_ids.*' => ['integer', 'distinct'],
            'description' => ['required', 'string', 'min:3', 'max:600'],
            'target' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:3', 'max:400'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_date' => ['required', 'date_format:Y-m-d'],
            'end_time' => ['required', 'date_format:H:i'],
            'result' => ['nullable', 'string', 'max:400'],
        ], [], [
            'day_type' => 'jenis lembur',
            'employee_ids' => 'karyawan yang ditugaskan',
            'description' => 'uraian pekerjaan',
            'target' => 'sasaran',
            'reason' => 'alasan',
            'start_date' => 'tanggal mulai',
            'start_time' => 'jam mulai',
            'end_date' => 'tanggal selesai',
            'end_time' => 'jam selesai',
            'result' => 'hasil pekerjaan',
        ]);

        $order = $this->overtime->create($unit, $maker, $user, [
            'day_type' => $validated['day_type'],
            'employee_ids' => $validated['employee_ids'],
            'description' => trim($validated['description']),
            'target' => trim($validated['target']),
            'reason' => trim($validated['reason']),
            'starts_at' => OvertimeOrderService::moment($validated['start_date'], $validated['start_time']),
            'ends_at' => OvertimeOrderService::moment($validated['end_date'], $validated['end_time']),
            'result' => filled($validated['result'] ?? null) ? trim($validated['result']) : null,
        ]);

        $this->events->overtimeOrder($order, $user);
        $this->activityLogger->log(ActivityEvent::Created, "Membuat form lembur {$order->number}", $order, unit: $unit->id);

        return $this->done("Form lembur {$order->number} terkirim. {$order->statusLabel()}.");
    }

    public function result(Request $request, OvertimeOrder $overtimeOrder): RedirectResponse
    {
        $validated = $request->validate(['result' => ['required', 'string', 'min:3', 'max:400']], [], ['result' => 'hasil pekerjaan']);
        $waiting = $overtimeOrder->status === OvertimeOrderStatus::MenungguHasil;
        $order = $this->overtime->fillResult($request->user(), $overtimeOrder, trim($validated['result']));

        if ($waiting) {
            $this->events->overtimeOrder($order, $request->user());
        }
        $this->activityLogger->log(ActivityEvent::Updated, "Mengisi hasil pekerjaan form lembur {$order->number}", $order, unit: $order->unit_id);

        return $this->done("Hasil pekerjaan tersimpan. {$order->statusLabel()}.");
    }

    public function approve(Request $request, OvertimeOrder $overtimeOrder): RedirectResponse
    {
        $note = $request->validate(['note' => ['nullable', 'string', 'max:255']])['note'] ?? null;
        $order = $this->overtime->sign($request->user(), $overtimeOrder, $note);

        $this->events->overtimeOrder($order, $request->user());
        $this->activityLogger->log(ActivityEvent::Updated, "Menandatangani form lembur {$order->number}", $order, unit: $order->unit_id);

        return $this->done($order->status === OvertimeOrderStatus::Selesai
            ? "Form lembur {$order->number} selesai ditandatangani."
            : "Form lembur {$order->number} Anda tandatangani.");
    }

    public function reject(Request $request, OvertimeOrder $overtimeOrder): RedirectResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'min:3', 'max:255']], [], ['note' => 'alasan'])['note'];
        $order = $this->overtime->reject($request->user(), $overtimeOrder, $note);

        $this->events->overtimeOrder($order, $request->user());
        $this->activityLogger->log(ActivityEvent::Updated, "Menolak form lembur {$order->number}", $order, unit: $order->unit_id);

        return $this->done("Form lembur {$order->number} ditolak.");
    }

    public function cancel(Request $request, OvertimeOrder $overtimeOrder): RedirectResponse
    {
        $order = $this->overtime->cancel($request->user(), $overtimeOrder);
        $this->activityLogger->log(ActivityEvent::Updated, "Membatalkan form lembur {$order->number}", $order, unit: $order->unit_id);

        return $this->done("Form lembur {$order->number} dibatalkan.");
    }

    /**
     * The SPKL as MKP prints it, with the digital signature of everyone who
     * has signed so far.
     */
    public function pdf(Request $request, OvertimeOrder $overtimeOrder, ReportSignatories $signatories): Response
    {
        $overtimeOrder->load(['employees', 'steps.employee', 'unit']);
        abort_unless($this->overtime->canView($request->user(), $overtimeOrder), 403);

        return $this->streamReportPdf($request, 'operator.lembur-pdf', [
            'order' => $overtimeOrder,
            'unitName' => $this->overtime->printedUnit($overtimeOrder->unit),
            'logo' => 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(public_path('logo/mkp.jpg'))),
            'signatures' => $overtimeOrder->steps
                ->filter(fn (OvertimeOrderStep $step): bool => $step->signed_at !== null)
                ->mapWithKeys(fn (OvertimeOrderStep $step): array => [$step->id => $signatories->signatureImage($step->employee)])
                ->all(),
            'timezone' => PresenceRecorder::TIMEZONE,
        ], 'SPKL-'.str_replace('/', '-', $overtimeOrder->number).'.pdf');
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
