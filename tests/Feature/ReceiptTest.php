<?php

use App\Actions\RenderReceipt;
use App\Models\Invoice;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('receipts use frozen details and escape customer text in all languages', function (string $language) {
    $invoice = Invoice::factory()->create(['status' => 'issued', 'number' => 'INV-000001', 'issued_at' => '2026-10-10 10:00:00', 'customer_snapshot' => ['name' => '<script>alert(1)</script>', 'address' => 'Damascus #1']]);
    $html = app(RenderReceipt::class)->handle($invoice, $language);
    expect($html)->toContain('&lt;script&gt;', 'Damascus #1', 'INV-000001', 'width:76mm', '2026-09-24', '2026-09-30', __('ui.weekly', [], $language === 'en' ? 'en' : 'ar'))->not->toContain('<script>alert(1)</script>');
    $this->actingAs(User::factory()->create())->get(route('receipts.show', [$invoice, 'language' => $language]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('invoices/receipt')->where('language', $language));
})->with(['ar', 'en', 'bilingual']);

test('drafts cannot be printed and unsupported languages are rejected', function () {
    $invoice = Invoice::factory()->create();
    $this->actingAs(User::factory()->create())->get(route('receipts.show', $invoice))->assertNotFound();
    $this->get(route('receipts.show', [$invoice, 'language' => 'bad']))->assertSessionHasErrors('language');
});

test('cancelled receipts distinguish the original amount from zero payable in every language', function (string $language) {
    $invoice = Invoice::factory()->create(['status' => 'void', 'number' => 'INV-CANCELLED', 'issued_at' => '2026-10-10 10:00:00']);

    $html = app(RenderReceipt::class)->handle($invoice, $language);

    $locale = $language === 'en' ? 'en' : 'ar';
    expect($html)->toContain(__('ui.void', [], $locale), __('ui.Original invoice amount (cancelled)', [], $locale));
    $totalLabel = $language === 'bilingual' ? __('ui.Total due', [], 'ar').' / '.__('ui.Total due', [], 'en') : __('ui.Total due', [], $locale);
    expect($html)->toContain($totalLabel.'</th><td><bdi>'.($language === 'en' ? '0.00' : '٠.٠٠').'</bdi>');
})->with(['ar', 'en', 'bilingual']);

test('browser printing requires authentication and records a validated print request', function () {
    $invoice = Invoice::factory()->create(['status' => 'issued', 'number' => 'INV-000001', 'issued_at' => '2026-10-10 10:00:00']);
    $url = route('receipts.store', $invoice);
    $this->post($url, ['language' => 'ar'])->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post($url, ['language' => 'invalid'])->assertSessionHasErrors('language');
    $this->assertDatabaseCount('audit_events', 0);

    $this->post($url, ['language' => 'bilingual'])->assertSessionHasNoErrors()->assertRedirect(route('receipts.show', [$invoice, 'language' => 'bilingual']));
    $this->assertDatabaseHas('audit_events', ['action' => 'invoice.print_requested', 'record_id' => $invoice->id]);
});
