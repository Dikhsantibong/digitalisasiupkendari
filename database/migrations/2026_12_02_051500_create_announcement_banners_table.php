<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcement_banners', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 150);
            $table->string('content_type', 16)->default('text');
            $table->text('message')->nullable();
            $table->string('image_path')->nullable();
            $table->string('tone', 16)->default('info');
            $table->json('target_roles')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcement_banners');
    }
};
