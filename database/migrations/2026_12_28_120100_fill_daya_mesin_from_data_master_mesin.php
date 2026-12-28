<?php

use App\Models\Machine;
use App\Services\Master\MachinePowerData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Log;

/**
 * Daya terpasang, DMN, DMN/SLO and DMP of 93 mesin from the user's "Data Master
 * Mesin" workbook (2026-12-28), in kW. Data only; it replaces the figures of
 * those mesin and touches nothing else. The old figures were partly MW (1,70)
 * under a kW label, so there is nothing worth going back to in down().
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Machine::query()->doesntExist()) {
            return;
        }

        $missing = app(MachinePowerData::class)->apply();

        if ($missing !== []) {
            Log::warning('Data daya mesin: tidak ada di Master Mesin, isi manual: '.implode(', ', $missing));
        }
    }

    public function down(): void {}
};
