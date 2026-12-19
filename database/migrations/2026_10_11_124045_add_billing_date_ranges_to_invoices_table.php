<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('period', 21)->change();
            $table->string('active_period', 21)->nullable()->change();
            $table->string('billing_cycle', 10)->default('weekly');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
        });
        DB::table('invoices')->orderBy('id')->chunkById(100, function ($invoices): void {
            foreach ($invoices as $invoice) {
                $start = Carbon::createFromFormat('!Y-m', $invoice->period);
                DB::table('invoices')->where('id', $invoice->id)->update([
                    'billing_cycle' => 'monthly',
                    'period_start' => $start->toDateString(),
                    'period_end' => $start->endOfMonth()->toDateString(),
                ]);
            }
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->date('period_start')->nullable(false)->change();
            $table->date('period_end')->nullable(false)->change();
            $table->index(['customer_id', 'status', 'period_start', 'period_end']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new LogicException('Date-range billing cannot be rolled back to monthly billing without losing billing periods.');
    }
};
