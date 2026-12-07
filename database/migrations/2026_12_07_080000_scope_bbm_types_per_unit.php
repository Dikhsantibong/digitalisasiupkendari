<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bbm_types', 'unit_id')) {
            Schema::table('bbm_types', function (Blueprint $table): void {
                $table->dropUnique(['code']);
                $table->foreignId('unit_id')->nullable()->after('id')->constrained('units')->cascadeOnDelete();
                $table->unique(['unit_id', 'code']);
            });
        }

        $this->backfillPerUnitBbmTypes();
    }

    public function down(): void
    {
        if (! Schema::hasColumn('bbm_types', 'unit_id')) {
            return;
        }

        DB::transaction(function (): void {
            $codes = DB::table('bbm_types')
                ->select('code', DB::raw('MIN(id) as keep_id'))
                ->groupBy('code')
                ->get();

            foreach ($codes as $row) {
                $otherIds = DB::table('bbm_types')
                    ->where('code', $row->code)
                    ->where('id', '!=', $row->keep_id)
                    ->pluck('id')
                    ->all();

                if ($otherIds !== []) {
                    DB::table('fuel_tanks')
                        ->whereIn('bbm_type_id', $otherIds)
                        ->update(['bbm_type_id' => $row->keep_id]);

                    DB::table('bbm_types')
                        ->whereIn('id', $otherIds)
                        ->delete();
                }
            }
        });

        Schema::table('bbm_types', function (Blueprint $table): void {
            $table->dropUnique(['unit_id', 'code']);
            $table->dropConstrainedForeignId('unit_id');
            $table->unique('code');
        });
    }

    private function backfillPerUnitBbmTypes(): void
    {
        $unitIds = DB::table('units')->orderBy('id')->pluck('id')->all();

        if ($unitIds === []) {
            return;
        }

        $globalTypes = DB::table('bbm_types')->whereNull('unit_id')->orderBy('id')->get();

        if ($globalTypes->isEmpty()) {
            return;
        }

        $now = now();

        DB::transaction(function () use ($unitIds, $globalTypes, $now): void {
            foreach ($unitIds as $unitId) {
                foreach ($globalTypes as $bbm) {
                    $unitBbmId = DB::table('bbm_types')
                        ->where('unit_id', $unitId)
                        ->where('code', $bbm->code)
                        ->value('id');

                    if (! $unitBbmId) {
                        $unitBbmId = DB::table('bbm_types')->insertGetId([
                            'unit_id' => $unitId,
                            'code' => $bbm->code,
                            'name' => $bbm->name,
                            'material_code' => $bbm->material_code,
                            'category' => $bbm->category,
                            'sort_order' => $bbm->sort_order,
                            'is_active' => $bbm->is_active,
                            'created_at' => $bbm->created_at ?? $now,
                            'updated_at' => $now,
                        ]);
                    }

                    DB::table('fuel_tanks')
                        ->where('unit_id', $unitId)
                        ->where('bbm_type_id', $bbm->id)
                        ->update(['bbm_type_id' => $unitBbmId]);
                }
            }

            $referencedIds = DB::table('fuel_tanks')
                ->whereNotNull('bbm_type_id')
                ->select('bbm_type_id');

            DB::table('bbm_types')
                ->whereNull('unit_id')
                ->whereNotIn('id', $referencedIds)
                ->delete();
        });
    }
};
