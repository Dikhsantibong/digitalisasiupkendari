<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bot WhatsApp (user, 2026-12-28): the commands sent to the broadcast number and
 * what became of them. Only commands are kept, never the other chats that reach
 * the number. A new table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bot_messages', function (Blueprint $table) {
            $table->id();
            $table->string('inbox_key', 100)->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender', 32);
            $table->string('text', 300);
            $table->boolean('read_by_ai')->default(false);
            $table->string('status', 20)->default('pending')->index();
            $table->string('document', 190)->nullable();
            $table->text('error')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bot_messages');
    }
};
