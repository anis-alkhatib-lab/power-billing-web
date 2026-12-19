<?php

use App\Models\User;
use App\Models\UserRole;
use Inertia\Testing\AssertableInertia as Assert;

test('the user manual requires authentication', function () {
    $this->get(route('user-manual'))->assertRedirect(route('login'));
});

test('every role can read the manual in its preferred language', function (UserRole $role, string $locale, string $billingTitle) {
    $user = User::factory()->create(['role' => $role, 'locale' => $locale]);

    $this->actingAs($user)->get(route('user-manual'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('user-manual')->where('locale', $locale)->has('manual.sections', 14)->where('manual.sections.1.id', 'daily-workflow')->where('manual.sections.3.title', $billingTitle)->where('manual.sections.7.id', 'pay-all')->where('manual.sections.8.id', 'staff-expenses')->where('manual.sections.12.id', 'backup'));
})->with([
    [UserRole::Owner, 'ar', 'الفوترة الأسبوعية والشهرية'],
    [UserRole::Accountant, 'en', 'Weekly and monthly billing'],
    [UserRole::Auditor, 'ar', 'الفوترة الأسبوعية والشهرية'],
    [UserRole::Auditor, 'en', 'Weekly and monthly billing'],
]);
