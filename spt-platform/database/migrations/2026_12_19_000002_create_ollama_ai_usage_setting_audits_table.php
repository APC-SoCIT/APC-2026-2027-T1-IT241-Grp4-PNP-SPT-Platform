<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ollama_ai_usage_setting_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('setting', 64);
            $table->unsignedTinyInteger('previous_value')->nullable();
            $table->unsignedTinyInteger('new_value');
            $table->timestamp('created_at')->useCurrent();
            $table->index(['setting', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ollama_ai_usage_setting_audits');
    }
};
