<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A logsheet filled once per hour for the whole unit instead of per mesin
 * (user, 2027-01-01: Beban Mesin dan Penyulang PLTD Langara).
 *
 * `logsheet_templates.unit_id` names the unit whose sheet the form is (null =
 * a form per mesin, as before). Its readings have tables of their own, so the
 * logsheets per mesin and everything read from them stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('logsheet_templates', function (Blueprint $table): void {
            $table->foreignId('unit_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('document_info')->nullable()->after('description');
        });

        Schema::create('operator_unit_logsheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('logsheet_templates')->cascadeOnDelete();
            $table->date('log_date');
            $table->string('operator_name')->nullable();
            $table->string('shift')->nullable();
            $table->string('status')->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('input_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['unit_id', 'template_id', 'log_date'], 'unit_logsheet_template_date_unique');
        });

        Schema::create('operator_unit_logsheet_readings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('logsheet_id')->constrained('operator_unit_logsheets')->cascadeOnDelete();
            $table->time('time_slot');
            $table->foreignId('parameter_id')->constrained('logsheet_parameters')->cascadeOnDelete();
            $table->decimal('value', 18, 4)->nullable();
            $table->string('value_text', 60)->nullable();
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['logsheet_id', 'time_slot', 'parameter_id'], 'unit_logsheet_reading_slot_param_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operator_unit_logsheet_readings');
        Schema::dropIfExists('operator_unit_logsheets');

        Schema::table('logsheet_templates', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn('document_info');
        });
    }
};
