<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * User (2026-12-29): the WhatsApp message should not look so plain. The blocks
 * write their own headings in bold; this is the title line in the template
 * itself. A title that was changed on the page is left as it is.
 */
return new class extends Migration
{
    private const TITLE = 'Laporan Data Engine PLN Nusantara Power';

    public function up(): void
    {
        $this->replace(self::TITLE, '*'.self::TITLE.'*');
    }

    public function down(): void
    {
        $this->replace('*'.self::TITLE.'*', self::TITLE);
    }

    private function replace(string $from, string $to): void
    {
        foreach (DB::table('broadcast_templates')->where('body', 'like', '%[[blok:data_engine]]%')->get(['id', 'body']) as $template) {
            $body = preg_replace('/^'.preg_quote($from, '/').'(?=\r?$)/m', $to, $template->body);

            if ($body !== $template->body) {
                DB::table('broadcast_templates')->where('id', $template->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }
};
