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
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('actor_name');
            $table->string('action');
            $table->string('record_type');
            $table->unsignedBigInteger('record_id');
            $table->string('result');
            $table->text('reason')->nullable();
            $table->json('details');
            $table->timestamp('created_at');
            $table->index(['record_type', 'record_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};
