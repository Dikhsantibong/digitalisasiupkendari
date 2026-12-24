<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * The logsheet template of PLTD Poasia Containerized (Coolant Temp IN / OUT) on
 * a fresh database: its migration finds no unit and no parameters there yet, so
 * it runs again once both are seeded. It does nothing when the template exists.
 */
class PoasiaContainerizedLogsheetSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        (require database_path('migrations/2026_12_24_100113_create_pltd_poasia_containerized_logsheet_template.php'))->up();
    }
}
