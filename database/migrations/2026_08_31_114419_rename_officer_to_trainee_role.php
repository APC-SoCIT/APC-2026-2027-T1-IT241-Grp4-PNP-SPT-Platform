<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // SQLite does not support MODIFY ENUM — just run the data migration.
        DB::statement("UPDATE users SET role = 'trainee' WHERE role = 'officer'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // SQLite does not support MODIFY ENUM — just reverse the data migration.
        DB::statement("UPDATE users SET role = 'officer' WHERE role = 'trainee'");
    }
};
