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
        Schema::table('users', function (Blueprint $table) {
            // F21: user LLM config (BYOK). The key column holds ciphertext,
            // so it must be TEXT or larger (Laravel encrypted cast).
            $table->string('llm_base_url')->nullable();
            $table->string('llm_model', 256)->nullable();
            $table->text('llm_api_key')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['llm_base_url', 'llm_model', 'llm_api_key']);
        });
    }
};
