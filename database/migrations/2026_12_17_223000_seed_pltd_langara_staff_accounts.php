<?php

use Database\Seeders\LangaraStaffSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new LangaraStaffSeeder)->run();
    }

    public function down(): void
    {
        // Data migration: previous demo accounts are intentionally not restored.
    }
};
