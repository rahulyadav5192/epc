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
        Schema::table('import_records', function (Blueprint $table) {
            $table->json('epc_data')->nullable();
            $table->string('epc_status', 20)->nullable();
            $table->dateTime('epc_fetched_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_records', function (Blueprint $table) {
            $table->dropColumn(['epc_data', 'epc_status', 'epc_fetched_at']);
        });
    }
};
