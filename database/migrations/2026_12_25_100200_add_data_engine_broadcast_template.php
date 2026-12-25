<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The chat the user gave (2026-12-25) as a ready template: Laporan Data Engine
 * per jam, one message per unit. Only the template — the group and the schedule
 * are chosen in Administrasi → Broadcast WhatsApp, so nothing is sent by itself.
 */
return new class extends Migration
{
    private const NAME = 'Laporan Data Engine per Jam';

    private const BODY = <<<'TEXT'
        Assalamu Alaikum Wr.Wb
        Laporan Data Engine PLN Nusantara Power
        Unit Pembangkitan Kendari, {tanggal_teks}
        Pukul : {jam} Wita


        [[blok:data_engine]]


        Barakallahu Fikhum dan Terima Kasih
        TEXT;

    public function up(): void
    {
        if (DB::table('broadcast_templates')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::table('broadcast_templates')->insert([
            'name' => self::NAME,
            'body' => self::BODY,
            'description' => 'Data tiap mesin per jam dari Logsheet dan Master Mesin, satu pesan per unit.',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('broadcast_templates')->where('name', self::NAME)->where('body', self::BODY)->delete();
    }
};
