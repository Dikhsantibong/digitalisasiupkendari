<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * The desktop month list (user, 2026-12-23): whoever opens Logsheet, Opname or
 * Lembar Mutasi from the menu starts on a table of the month and opens one
 * row's sheet through "Detail". A link that names a sheet (its date, machine
 * or shift) opens that sheet directly, as before; the phone always does.
 */
trait ListsByMonth
{
    /**
     * The month ("Y-m") whose list the request opens; null when the request
     * names a sheet.
     */
    private function listedMonth(Request $request, string ...$sheetKeys): ?string
    {
        if ($request->anyFilled($sheetKeys)) {
            return null;
        }

        $bulan = $request->string('bulan')->toString();

        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $bulan) === 1
            ? $bulan
            : Carbon::now('Asia/Makassar')->format('Y-m');
    }
}
