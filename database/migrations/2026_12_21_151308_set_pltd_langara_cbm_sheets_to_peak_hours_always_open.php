<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Logsheet CBM PLTD Langara (user, 2026-12-21): the CBM lembar (cbm-1,
 * cbm-2) are read only at the peak hours 18:00–21:00, and those hours never
 * lock (`always_open`), so they stay fillable and editable. Data only — the
 * other lembar, parameters and readings stay as they are.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TEMPLATES = ['man-1-pltd-langara', 'man-2-pltd-langara', 'caterpillar-pltd-langara', 'cummins-pltd-langara', 'mitsubishi-pltd-langara'];

    /** @var list<string> */
    private const CBM_SHEETS = ['cbm-1', 'cbm-2'];

    /** @var list<string> */
    private const PEAK_SLOTS = ['18:00', '19:00', '20:00', '21:00'];

    public function up(): void
    {
        $this->rewrite(fn (array $sheet): array => array_merge($sheet, [
            'slots' => self::PEAK_SLOTS,
            'interval' => 'Jam 18:00 - 21:00',
            'always_open' => true,
        ]));
    }

    public function down(): void
    {
        $hourly = array_map(fn (int $hour): string => sprintf('%02d:00', $hour), range(1, 24));

        $this->rewrite(function (array $sheet) use ($hourly): array {
            unset($sheet['always_open']);

            return array_merge($sheet, ['slots' => $hourly, 'interval' => 'Setiap Jam']);
        });
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function rewrite(callable $change): void
    {
        foreach (DB::table('logsheet_templates')->whereIn('code', self::TEMPLATES)->get(['id', 'sheets']) as $template) {
            $sheets = json_decode((string) $template->sheets, true);
            if (! is_array($sheets)) {
                continue;
            }

            $updated = array_map(
                fn ($sheet) => is_array($sheet) && in_array($sheet['key'] ?? null, self::CBM_SHEETS, true) ? $change($sheet) : $sheet,
                $sheets,
            );

            if ($updated !== $sheets) {
                DB::table('logsheet_templates')->where('id', $template->id)->update(['sheets' => json_encode($updated)]);
            }
        }
    }
};
