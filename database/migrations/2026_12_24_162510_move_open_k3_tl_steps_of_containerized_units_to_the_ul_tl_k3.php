<?php

use App\Enums\EmployeePosition;
use App\Enums\ReportModule;
use App\Enums\UnitTlStructure;
use App\Models\Unit;
use App\Services\Reports\ReportSignatories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The K3 reports of a containerized unit are signed by the TL K3 of its UL, no
 * longer by the TL Operasi (user, 2026-12-25). Reports already diajukan froze
 * the former signer there; move only the K3 steps not signed yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        $signatories = app(ReportSignatories::class);

        foreach (Unit::query()->where('tl_structure', UnitTlStructure::Containerized->value)->get() as $unit) {
            $approver = $signatories->approver($unit, EmployeePosition::TeamLeaderK3);
            if ($approver['position'] !== EmployeePosition::TeamLeaderK3 || $approver['employee'] === null) {
                continue;
            }

            DB::table('report_workflow_steps')
                ->whereIn('report_workflow_id', DB::table('report_workflows')
                    ->where('unit_id', $unit->id)
                    ->whereIn('module', [ReportModule::K3->value, ReportModule::K3Pengusahaan->value])
                    ->where('status', '!=', 'final')
                    ->select('id'))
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
