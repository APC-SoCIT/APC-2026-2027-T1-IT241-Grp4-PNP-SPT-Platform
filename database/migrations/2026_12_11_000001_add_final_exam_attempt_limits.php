<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Final exam retake rules:
     * - Each exam draws a random set of questions from the bank. The set is
     *   saved on the enrollment when the trainee opens the exam (so a refresh
     *   can't swap questions) and on the attempt when it is graded.
     * - A trainee gets 3 attempts. Only attempts made on or after
     *   enrollments.exam_attempts_since count, so everyone starts with a clean
     *   3 when this goes live.
     * - After the 3rd fail the course is reset: those attempts get reset_at
     *   (shown as "Course reset" in history, no longer counted) and the
     *   trainee redoes every lesson.
     * - exam_settings.question_count becomes "questions per exam". Until now it
     *   just mirrored the bank size, so existing courses go back to null,
     *   meaning "use the whole bank", until an admin sets a number.
     */
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->json('question_ids')->nullable()->after('answers');
            $table->timestamp('reset_at')->nullable()->after('archived_at');
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->json('exam_question_ids')->nullable();
            $table->timestamp('exam_attempts_since')->nullable();
        });

        Schema::table('exam_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('question_count')->nullable()->default(null)->change();
        });

        DB::table('enrollments')->update(['exam_attempts_since' => now()]);
        DB::table('exam_settings')->update(['question_count' => null]);
    }

    public function down(): void
    {
        DB::table('exam_settings')->whereNull('question_count')->update(['question_count' => 50]);

        Schema::table('exam_settings', function (Blueprint $table) {
            $table->unsignedSmallInteger('question_count')->default(50)->nullable(false)->change();
        });

        Schema::table('enrollments', function (Blueprint $table) {
            $table->dropColumn(['exam_question_ids', 'exam_attempts_since']);
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['question_ids', 'reset_at']);
        });
    }
};
