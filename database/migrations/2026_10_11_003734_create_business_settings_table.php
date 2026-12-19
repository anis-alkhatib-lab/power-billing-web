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
        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->string('company_name')->default('Power Billing');
            $table->string('company_address')->nullable();
            $table->string('company_phone')->nullable();
            $table->string('billing_language')->default('ar');
            $table->string('timezone')->default('Asia/Damascus');
            $table->string('currency')->default('SYP');
            $table->string('exchange_policy')->default('explicit');
            $table->string('invoice_prefix')->default('INV');
            $table->string('receipt_prefix')->default('REC');
            $table->unsignedBigInteger('next_invoice_number')->default(1);
            $table->unsignedBigInteger('next_receipt_number')->default(1);
            $table->unsignedInteger('due_days')->default(14);
            $table->timestamps();
        });
        DB::table('business_settings')->insert(['id' => 1]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_settings');
    }
};
