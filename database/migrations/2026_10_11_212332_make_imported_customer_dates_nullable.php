<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->date('service_started_on')->nullable()->change();
            $table->date('opening_reading_on')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('customers')->whereNull('service_started_on')->orWhereNull('opening_reading_on')->exists()) {
            throw new RuntimeException('Set missing customer dates before rolling back this migration.');
        }
        Schema::table('customers', function (Blueprint $table) {
            $table->date('service_started_on')->nullable(false)->change();
            $table->date('opening_reading_on')->nullable(false)->change();
        });
    }
};
