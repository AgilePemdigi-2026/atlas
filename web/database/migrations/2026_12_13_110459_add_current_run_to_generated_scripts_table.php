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
        Schema::table('generated_scripts', function (Blueprint $table) {
            $table->uuid('current_run_id')->nullable();
            $table->string('current_run_state', 20)->nullable();
            $table->timestamp('current_run_deadline')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('generated_scripts', function (Blueprint $table) {
            $table->dropColumn(['current_run_id', 'current_run_state', 'current_run_deadline']);
        });
    }
};
