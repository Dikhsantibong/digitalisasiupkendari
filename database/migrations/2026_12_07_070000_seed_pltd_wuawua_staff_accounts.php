<?php

use Database\Seeders\WuawuaStaffSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new WuawuaStaffSeeder)->run();
    }

    public function down(): void
    {
        // Data migration: previous demo accounts are intentionally not restored.
    }
};
