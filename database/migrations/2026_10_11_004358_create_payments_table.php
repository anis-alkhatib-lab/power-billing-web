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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('number')->unique();
            $table->string('currency', 3);
            $table->bigInteger('amount_minor');
            $table->bigInteger('syp_minor');
            $table->string('exchange_rate', 30)->nullable();
            $table->date('received_on');
            $table->text('notes')->nullable();
            $table->uuid('request_key')->unique();
            $table->timestamps();
            $table->index(['customer_id', 'received_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
