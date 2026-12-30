<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_feedback_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('user_feedbacks')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_admin')->default(false);
            $table->text('message');
            $table->string('attachment_path')->nullable();
            $table->timestamps();

            $table->index(['feedback_id', 'id']);
        });

        // Backfill existing single admin_reply values into the chat thread table.
        DB::table('user_feedbacks')
            ->whereNotNull('admin_reply')
            ->where('admin_reply', '!=', '')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                $inserts = [];
                foreach ($rows as $row) {
                    $timestamp = $row->replied_at ?? $row->updated_at ?? $row->created_at;
                    $inserts[] = [
                        'feedback_id' => $row->id,
                        'user_id' => $row->replied_by,
                        'is_admin' => true,
                        'message' => $row->admin_reply,
                        'attachment_path' => null,
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ];
                }

                if ($inserts !== []) {
                    DB::table('user_feedback_messages')->insert($inserts);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_feedback_messages');
    }
};
