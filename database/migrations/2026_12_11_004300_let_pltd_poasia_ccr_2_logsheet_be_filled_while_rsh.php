<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PLTD Poasia, Logsheet CCR 2 (Penyulang Outgoing) — user, 2026-12-11: the
 * feeders are still read while the machine is standby (RSH), so this lembar
 * stays fillable in RSH (sheet `fill_statuses`). Every other lembar keeps
 * filling only while OPS. Editable later in Template Form Mesin → Lembar & Jam.
 */
return new class extends Migration
{
    private const TEMPLATE = 'mirrlees-pltd-poasia';

    private const SHEET = 'ccr-02';

    public function up(): void
    {
        $this->setFillStatuses(['RSH']);
    }

    public function down(): void
    {
        $this->setFillStatuses(null);
    }

    /**
     * @param  list<string>|null  $statuses
     */
    private function setFillStatuses(?array $statuses): void
    {
        $template = DB::table('logsheet_templates')->where('code', self::TEMPLATE)->first(['id', 'sheets']);

        if ($template === null || $template->sheets === null) {
            return;
        }

        $sheets = json_decode((string) $template->sheets, true);

        if (! is_array($sheets)) {
            return;
        }

        foreach ($sheets as $index => $sheet) {
            if (($sheet['key'] ?? null) !== self::SHEET) {
                continue;
            }

            if ($statuses === null) {
                unset($sheets[$index]['fill_statuses']);
            } else {
                $sheets[$index]['fill_statuses'] = $statuses;
            }
        }

        DB::table('logsheet_templates')->where('id', $template->id)->update(['sheets' => json_encode(array_values($sheets)), 'updated_at' => now()]);
    }
};
