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
            $table->string('run_status', 20)->nullable();
            $table->json('run_results')->nullable();
            $table->text('run_output')->nullable();
            $table->timestamp('ran_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('generated_scripts', function (Blueprint $table) {
            $table->dropColumn(['run_status', 'run_results', 'run_output', 'ran_at']);
        });
    }
};
