<?php

namespace App\Actions;

use App\Models\Invoice;

class RenderReceipt
{
    public function handle(Invoice $invoice, string $language): string
    {
        $locale = $language === 'en' ? 'en' : 'ar';
        $label = fn (string $key): string => $language === 'bilingual' ? __('ui.'.$key, [], 'ar').' / '.__('ui.'.$key, [], 'en') : __('ui.'.$key, [], $locale);
        $decimal = function (string $value) use ($locale): string {
            return $locale === 'ar' ? strtr($value, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']) : $value;
        };
        $c = $invoice->calculation;
        $rows = [
            ['Previous reading', $decimal($c['previous_reading'])], ['Current reading', $decimal($c['current_reading'])],
            ['Consumption (kWh)', $decimal($c['consumption'])], ['Energy rate (SYP)', $decimal($c['energy_rate'])],
            ['Energy charge', $decimal(Money::decimal($c['energy_minor']))], ['Subscribed amperes', $decimal($c['amperes'])],
            ['Ampere rate (SYP)', $decimal($c['ampere_rate'])], ['Subscription charge', $decimal(Money::decimal($c['subscription_minor']))],
            ['Discount', $decimal(Money::decimal($c['discount_minor']))],
        ];
        if ($invoice->status === 'void') {
            $rows[] = ['Original invoice amount (cancelled)', $decimal(Money::decimal($c['total_minor']))];
        }
        $rows[] = ['Total due', $decimal(Money::decimal($invoice->status === 'void' ? 0 : $c['total_minor']))];

        return view('receipt', compact('invoice', 'locale', 'language', 'label', 'rows'))->render();
    }
}
