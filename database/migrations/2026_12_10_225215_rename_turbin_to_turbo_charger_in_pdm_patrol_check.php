<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Checklist Patrol Check PdM (user, 2026-12-11): "Turbin" becomes "Turbo
 * Charger". The saved rows of the two default items named after it follow;
 * any other text typed by the user is left as it is.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const RENAMES = [
        'Bearing Turbin' => 'Bearing Turbo Charger',
        'Shaft Turbin: bunyi abnormal' => 'Shaft Turbo Charger: bunyi abnormal',
    ];

    public function up(): void
    {
        $this->rename(self::RENAMES);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::RENAMES));
    }

    /**
     * @param  array<string, string>  $renames
     */
    private function rename(array $renames): void
    {
        DB::table('pdm_form_items')
            ->join('pdm_form_documents', 'pdm_form_documents.id', '=', 'pdm_form_items.pdm_form_document_id')
            ->where('pdm_form_documents.form', 'checklist-patrol-check')
            ->where('pdm_form_items.section', 'turbin')
            ->select('pdm_form_items.id', 'pdm_form_items.data')
            ->orderBy('pdm_form_items.id')
            ->get()
            ->each(function (object $row) use ($renames): void {
                $data = json_decode((string) $row->data, true);
                $item = is_array($data) ? ($data['item'] ?? null) : null;
                if (is_string($item) && isset($renames[$item])) {
                    $data['item'] = $renames[$item];
                    DB::table('pdm_form_items')->where('id', $row->id)->update(['data' => json_encode($data)]);
                }
            });
    }
};
