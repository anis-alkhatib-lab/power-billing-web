<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveBusinessSettingRequest;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BusinessSettingController extends Controller
{
    public function edit(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('settings/system', ['settings' => BusinessSetting::current()]);
    }

    public function update(SaveBusinessSettingRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            BusinessSetting::query()->whereKey(1)->update(['updated_at' => now()]);
            $settings = BusinessSetting::current();
            $before = $settings->toArray();
            $settings->update($request->validated());
            AuditEvent::record($request->user(), 'settings.updated', $settings, ['before' => $before, 'after' => $settings->toArray()]);
        }, 3);

        return back();
    }
}
