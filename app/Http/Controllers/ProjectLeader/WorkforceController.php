<?php

namespace App\Http\Controllers\ProjectLeader;

use App\Enums\ActivityEvent;
use App\Enums\ContractStatus;
use App\Enums\EducationLevel;
use App\Enums\PermissionName;
use App\Http\Controllers\Concerns\ResolvesProjectUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\ProjectLeader\WorkforceRequest;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Services\ActivityLogger;
use App\Services\Operator\PresenceRecorder;
use App\Services\ProjectLeader\WorkforceRoster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Data Tenaga Kerja (user, 2026-12-24): the kontrak & data pribadi columns of
 * Master Pegawai for the tenaga kerja of the unit, typed or pasted in one
 * sheet. Nothing is stored twice — the columns are those of the employee. Nama,
 * NID, jabatan, sertifikat and berkas are only changed in Master Pegawai.
 */
class WorkforceController extends Controller
{
    use ResolvesProjectUnit;

    public function __construct(
        private readonly WorkforceRoster $roster,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function edit(Request $request): Response
    {
        $this->authorizeProjectLeader($request);
        [$unit, $month, $year] = $this->projectTarget($request);
        $user = $request->user();
        $today = Carbon::now(PresenceRecorder::TIMEZONE)->toDateString();

        return Inertia::render('project-leader/input/tenaga-kerja/index', [
            'employees' => $this->roster->employees($unit)->map(fn (Employee $e): array => [
                'id' => $e->id,
                'name' => $e->name,
                'nip' => $e->nip,
                'position' => $e->position,
                // Only said of someone from another unit (Tim CBM PDM of UP Kendari).
                'unit' => $e->unit_id === $unit->id ? null : $e->unit?->name,
                'contract_status' => $e->contract_status?->value,
                'address' => $e->address,
                'id_card_number' => $e->id_card_number,
                'npwp' => $e->npwp,
                'personal_email' => $e->personal_email,
                'phone' => $e->phone,
                'education_level' => $e->education_level?->value,
                'notes' => $e->notes,
                'bpjs_kpj' => $e->bpjs_kpj,
                'bpjs_member_code' => $e->bpjs_member_code,
                'bpjs_health_number' => $e->bpjs_health_number,
                'dplk_account_number' => $e->dplk_account_number,
                'certificates' => $e->certificates->map(fn (EmployeeCertificate $c): array => [
                    'name' => $c->name,
                    'valid_until' => $c->valid_until?->toDateString(),
                    'expired' => $c->valid_until !== null && $c->valid_until->toDateString() < $today,
                ])->all(),
            ])->all(),
            'filters' => ['unit_id' => $unit->id, 'month' => $month, 'year' => $year],
            'options' => [
                ...$this->projectOptions($user, $year),
                'contract_statuses' => array_map(fn (ContractStatus $s): array => ['value' => $s->value, 'label' => $s->label()], ContractStatus::cases()),
                'education_levels' => array_map(fn (EducationLevel $l): array => ['value' => $l->value, 'label' => $l->label()], EducationLevel::cases()),
            ],
            'can_write' => $user->hasPermissionTo(PermissionName::ProjectLeaderWrite),
        ]);
    }

    public function update(WorkforceRequest $request): RedirectResponse
    {
        $unit = $this->projectUnit($request->user(), $request->integer('unit_id'));
        $changes = $request->changes();
        $employees = $this->roster->employees($unit)->whereIn('id', array_keys($changes));

        if ($employees->count() !== count($changes)) {
            throw ValidationException::withMessages(['rows' => 'Ada pegawai yang bukan tenaga kerja unit ini. Muat ulang halaman, lalu coba lagi.']);
        }

        $changed = DB::transaction(function () use ($changes, $employees): array {
            $changed = [];
            foreach ($employees as $employee) {
                $employee->fill($changes[$employee->id]);
                if ($employee->isDirty()) {
                    $changed[$employee->name] = array_keys($employee->getDirty());
                    // Jabatan and unit do not change here: nothing for the saving hook to work out.
                    $employee->saveQuietly();
                }
            }

            return $changed;
        });

        if ($changed !== []) {
            // Which columns, never the numbers themselves.
            $this->activityLogger->log(ActivityEvent::Updated, "Mengubah Data Tenaga Kerja Project Leader {$unit->name} (".count($changed).' pegawai)', $unit, properties: ['changed' => $changed], unit: $unit->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $changed === [] ? 'Tidak ada data yang berubah.' : count($changed).' data pegawai diperbarui di Master Pegawai.']);

        return back();
    }
}
