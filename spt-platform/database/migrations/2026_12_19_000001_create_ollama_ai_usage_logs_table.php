<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ollama_ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_id', 36)->nullable()->index();
            $table->string('model', 128);
            $table->string('stage', 24);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('num_ctx')->default(0);
            $table->unsignedInteger('context_chars')->default(0);
            $table->unsignedSmallInteger('chunks_sent')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->string('status', 32);
            $table->string('outcome', 24)->default('error');
            $table->boolean('is_test')->default(false);
            $table->boolean('is_demo')->default(false);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['created_at', 'stage', 'status']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ollama_ai_usage_logs');
    }
};
