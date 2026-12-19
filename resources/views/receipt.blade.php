<!doctype html>
<html lang="{{ $locale }}" dir="{{ $locale === 'ar' ? 'rtl' : 'ltr' }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $invoice->number }}</title>
<style>
@page { size: 80mm 220mm; margin: 0; }
* { box-sizing: border-box; }
html,body { margin:0; padding:0; background:#fff; color:#000; font-family:Arial,Tahoma,sans-serif; font-size:10pt; }
.receipt { width:76mm; max-width:100%; padding:3mm 2mm; margin:0 auto; overflow-wrap:anywhere; }
h1 { font-size:13pt; margin:0 0 2mm; text-align:center; }
.address { font-size:12pt; text-align:center; margin:0 0 3mm; }
h2 { font-size:12pt; text-align:center; margin:3mm 0 2mm; border-block:1px solid #000; padding:2mm 0; }
table { width:100%; border-collapse:collapse; table-layout:fixed; }
th,td { padding:1mm 0; vertical-align:top; border-bottom:1px dotted #777; }
th { text-align:start; width:64%; font-weight:normal; }
td { text-align:center; width:36%; }
.total { font-size:12pt; font-weight:bold; border-block:2px solid #000; }
.total th { font-weight:bold; }
footer { text-align:center; font-size:11pt; margin-top:4mm; }
.company { text-align:center; font-size:9pt; margin-top:4mm; }
.void { border:2px solid #000; text-align:center; font-weight:bold; padding:2mm; }
tr { break-inside:avoid; }
</style></head><body><main class="receipt">
@if($invoice->status === 'void')<p class="void">{{ $label('VOID — not payable') }}</p>@endif
<h1><bdi>{{ $invoice->customer_snapshot['name'] }}</bdi></h1>
<p class="address"><bdi>{{ $invoice->customer_snapshot['address'] }}</bdi></p>
<h2>{{ $label('Invoice details') }}</h2>
<table><tbody>
<tr><th>{{ $label('Invoice number') }}</th><td><bdi>{{ $invoice->number }}</bdi></td></tr>
<tr><th>{{ $label('Status') }}</th><td>{{ $label($invoice->status) }}</td></tr>
<tr><th>{{ $label('Issue date') }}</th><td><bdi>{{ substr($invoice->issued_at ?? '', 0, 10) }}</bdi></td></tr>
<tr><th>{{ $label('Billing cycle') }}</th><td>{{ $label($invoice->billing_cycle) }}</td></tr>
<tr><th>{{ $label('Billing period') }}</th><td><bdi>{{ $invoice->period_start }}</bdi><br><bdi>{{ $invoice->period_end }}</bdi></td></tr>
<tr><th>{{ $label('Meter reference') }}</th><td><bdi>{{ $invoice->customer_snapshot['meter_reference'] ?? '—' }}</bdi></td></tr>
</tbody></table><h2>{{ $label('Meter readings') }}</h2>
<table><tbody>@foreach($rows as [$key, $value])<tr @class(['total' => $key === 'Total due'])><th>{{ $label($key) }}</th><td><bdi>{{ $value }}</bdi></td></tr>@endforeach</tbody></table>
<p class="company">{{ $label('SYP') }}</p>
<footer>{{ $label('Thank you') }}</footer>
@if($invoice->company_snapshot)<div class="company"><bdi>{{ $invoice->company_snapshot['company_name'] }}</bdi><br><bdi>{{ $invoice->company_snapshot['company_address'] ?? '' }}</bdi><br><bdi>{{ $invoice->company_snapshot['company_phone'] ?? '' }}</bdi></div>@endif
</main></body></html>
