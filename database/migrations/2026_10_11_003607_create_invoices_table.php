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
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('tariff_id')->constrained()->restrictOnDelete();
            $table->string('period', 7);
            $table->string('active_period', 7)->nullable();
            $table->date('reading_on');
            $table->string('status', 20);
            $table->string('number')->nullable()->unique();
            $table->timestamp('issued_at')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->foreignId('replaces_invoice_id')->nullable()->constrained('invoices')->restrictOnDelete();
            $table->bigInteger('total_minor');
            $table->json('calculation');
            $table->json('customer_snapshot');
            $table->json('company_snapshot')->nullable();
            $table->timestamps();
            $table->unique(['customer_id', 'active_period']);
            $table->index(['status', 'period']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
