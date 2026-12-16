<?php

namespace App\Console\Commands;

use App\Models\Unit;
use App\Services\Har\HarLogbookAutoFill;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('har:sync-logbook-mutasi {--date= : Tanggal (Y-m-d); bawaan hari ini dan kemarin} {--days= : Jumlah hari ke belakang dari --date / hari ini} {--unit= : Unit id saja}')]
#[Description('Isi & simpan otomatis Logbook Mutasi Harian Tim Pemeliharaan dari seluruh input Pemeliharaan hari itu')]
class SyncHarLogbookMutasi extends Command
{
    public function handle(HarLogbookAutoFill $autoFill): int
    {
        $end = $this->option('date') ? Carbon::parse((string) $this->option('date')) : Carbon::today();
        // By default today and yesterday, so an input saved late at night is not missed.
        $days = max(1, (int) ($this->option('days') ?: ($this->option('date') ? 1 : 2)));

        $units = Unit::query()->where('is_active', true)
            ->when($this->option('unit'), fn ($query, $unit) => $query->whereKey((int) $unit))
            ->orderBy('id')->get();

        $saved = 0;
        foreach ($units as $unit) {
            for ($offset = 0; $offset < $days; $offset++) {
                if ($autoFill->sync($unit, $end->copy()->subDays($offset)) !== null) {
                    $saved++;
                }
            }
        }

        $this->info("{$saved} logbook mutasi harian diisi otomatis.");

        return self::SUCCESS;
    }
}
