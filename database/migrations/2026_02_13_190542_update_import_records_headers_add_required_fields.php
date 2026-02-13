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
            $table->dropIndex(['zip_code']);
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->date('dob')->nullable();
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->renameColumn('address_1', 'add1');
            $table->renameColumn('address_2', 'add2');
            $table->renameColumn('zip_code', 'postcode');
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->index('add1');
            $table->index('add2');
            $table->index('postcode');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('import_records', function (Blueprint $table) {
            $table->dropIndex(['add1']);
            $table->dropIndex(['add2']);
            $table->dropIndex(['postcode']);
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->renameColumn('add1', 'address_1');
            $table->renameColumn('add2', 'address_2');
            $table->renameColumn('postcode', 'zip_code');
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->dropColumn(['title', 'phone', 'email', 'dob']);
        });

        Schema::table('import_records', function (Blueprint $table) {
            $table->index('zip_code');
        });
    }
};
