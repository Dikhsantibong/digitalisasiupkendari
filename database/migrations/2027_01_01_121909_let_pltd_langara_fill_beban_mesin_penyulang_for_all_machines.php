<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet Beban Mesin dan Penyulang PLTD Langara (FMKD-306-14.2.1-Ff): one
 * sheet per day for all mesin, filled every hour (user, 2027-01-01). Its
 * template existed since 2026-12-19 but no mesin used it, so nobody could open
 * it; it now belongs to the unit.
 *
 * The columns, hours and readings of every template stay as they are.
 */
return new class extends Migration
{
    private const CODE = 'beban-mesin-penyulang-pltd-langara';

    public function up(): void
    {
        $unitId = DB::table('units')->where('code', 'PLTD-LANGARA')->value('id');
        if ($unitId === null) {
            return;
        }

        // Removed from Master Data in the meantime: the form is made again.
        if (DB::table('logsheet_templates')->where('code', self::CODE)->doesntExist()) {
            (require database_path('migrations/2026_12_19_171500_create_pltd_langara_beban_mesin_penyulang_logsheet_template.php'))->up();
        }

        DB::table('logsheet_templates')->where('code', self::CODE)->update([
            'unit_id' => $unitId,
            'document_info' => 'No. Dokumen FMKD-306-14.2.1-Ff · Revisi 01 · 15 Oktober 2024',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('logsheet_templates')->where('code', self::CODE)->update(['unit_id' => null, 'document_info' => null]);
    }
};
