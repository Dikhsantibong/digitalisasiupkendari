<?php

use App\Models\Feeder;
use App\Models\Unit;
use Illuminate\Database\Migrations\Migration;

/**
 * Master feeder PLTD Langara given by the user (2026-12-21): Munse and
 * Langara. The placeholder rows "Penyulang #1/#2 PLTD Langara" are renamed in
 * place (their ids and readings stay); missing rows are created. Data only —
 * the feeders table is not changed, other units are not touched.
 */
return new class extends Migration
{
    /** @var list<array{placeholder: string, name: string, sort_order: int}> */
    private const FEEDERS = [
        ['placeholder' => 'Penyulang #1 PLTD Langara', 'name' => 'Munse', 'sort_order' => 1],
        ['placeholder' => 'Penyulang #2 PLTD Langara', 'name' => 'Langara', 'sort_order' => 2],
    ];

    public function up(): void
    {
        $unit = Unit::query()->where('name', 'PLTD Langara')->first();
        if ($unit === null) {
            return;
        }

        foreach (self::FEEDERS as $row) {
            $feeder = Feeder::query()->where('unit_id', $unit->id)->where('name', $row['name'])->first()
                ?? Feeder::query()->where('unit_id', $unit->id)->where('name', $row['placeholder'])->first()
                ?? new Feeder(['unit_id' => $unit->id, 'feeder_type' => 'outgoing']);

            $feeder->fill(['name' => $row['name'], 'sort_order' => $row['sort_order'], 'is_active' => true])->save();
        }
    }

    public function down(): void
    {
        $unit = Unit::query()->where('name', 'PLTD Langara')->first();
        if ($unit === null) {
            return;
        }

        foreach (self::FEEDERS as $row) {
            Feeder::query()->where('unit_id', $unit->id)->where('name', $row['name'])->update(['name' => $row['placeholder']]);
        }
    }
};
