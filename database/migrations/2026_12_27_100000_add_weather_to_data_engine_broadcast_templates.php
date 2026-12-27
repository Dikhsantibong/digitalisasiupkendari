<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The weather of the unit below its Data Engine (user, 2026-12-27), in every
 * template that carries the Data Engine block. The rest of a template the admin
 * edited stays as it is; without OPENWEATHER_API_KEY the block writes nothing.
 */
return new class extends Migration
{
    private const WEATHER = "\n\n\n[[blok:cuaca]]";

    public function up(): void
    {
        foreach (DB::table('broadcast_templates')->get(['id', 'body']) as $template) {
            if (preg_match('/\[\[\s*blok\s*:\s*cuaca\s*\]\]/i', $template->body) === 1) {
                continue;
            }

            $body = preg_replace('/\[\[\s*blok\s*:\s*data_engine\s*\]\]/i', '$0'.self::WEATHER, $template->body, 1, $added);

            if ($added === 1) {
                DB::table('broadcast_templates')->where('id', $template->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        foreach (DB::table('broadcast_templates')->where('body', 'like', '%[[blok:cuaca]]%')->get(['id', 'body']) as $template) {
            DB::table('broadcast_templates')->where('id', $template->id)->update(['body' => str_replace(self::WEATHER, '', $template->body)]);
        }
    }
};
