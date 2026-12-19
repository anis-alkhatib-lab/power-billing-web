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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name');
            $table->string('category', 20);
            $table->text('address');
            $table->string('amperes', 30);
            $table->string('discount_type', 20);
            $table->string('discount_value', 30);
            $table->date('service_started_on');
            $table->string('status', 20);
            $table->string('opening_reading', 30);
            $table->date('opening_reading_on');
            $table->string('phone', 50)->nullable();
            $table->string('area')->nullable();
            $table->string('meter_reference')->nullable();
            $table->string('shop_name')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['name', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
