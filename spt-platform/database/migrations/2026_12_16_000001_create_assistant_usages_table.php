<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One row per request to Gemini. Counts only: never what a trainee typed. */
    public function up(): void
    {
        Schema::create('assistant_usages', function (Blueprint $table) {
            $table->id();
            // answered | rejected (out of scope) | failed (no usable reply)
            $table->string('outcome', 20);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('model', 80);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_usages');
    }
};
