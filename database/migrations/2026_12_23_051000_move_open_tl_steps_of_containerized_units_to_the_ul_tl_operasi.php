<?php

use App\Enums\EmployeePosition;
use App\Enums\UnitTlStructure;
use App\Models\Unit;
use App\Services\Reports\ReportSignatories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A containerized unit has no TL: the TL step of its reports belongs to the TL
 * Operasi of its UL (user, 2026-12-23). Reports already diajukan froze the
 * Project Leader (or a former TL) there; move only the steps not signed yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        $signatories = app(ReportSignatories::class);

        foreach (Unit::query()->where('tl_structure', UnitTlStructure::Containerized->value)->get() as $unit) {
            $approver = $signatories->approver($unit, EmployeePosition::TeamLeaderOperasi);
            if ($approver['position'] !== EmployeePosition::TeamLeaderOperasi || $approver['employee'] === null) {
                continue;
            }

            DB::table('report_workflow_steps')
                ->whereIn('report_workflow_id', DB::table('report_workflows')->where('unit_id', $unit->id)->where('status', '!=', 'final')->select('id'))
                ->where('stage', 'pengesahan')
                ->where('sequence', 2)
                ->whereNull('signed_at')
                ->update([
                    'position' => $approver['position']->value,
                    'employee_id' => $approver['employee']->id,
                ]);
        }
    }

    /** The former signer is not kept, and signed steps were never touched. */
    public function down(): void {}
};
