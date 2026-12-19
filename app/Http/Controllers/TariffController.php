<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveTariffRequest;
use App\Models\AuditEvent;
use App\Models\BusinessSetting;
use App\Models\Invoice;
use App\Models\Tariff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TariffController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('settings/tariffs', ['tariffs' => Tariff::query()->orderByDesc('effective_on')->get()]);
    }

    public function store(SaveTariffRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            BusinessSetting::query()->whereKey(1)->update(['updated_at' => now()]);
            $latest = Invoice::query()->whereNotNull('issued_at')->max('period_end');
            if ($latest && $request->string('effective_on')->toString() <= $latest) {
                throw ValidationException::withMessages(['effective_on' => __('ui.New tariffs must start after the last issued billing period.')]);
            }
            $tariff = Tariff::query()->create($request->validated());
            AuditEvent::record($request->user(), 'tariff.created', $tariff, $tariff->toArray());
        }, 3);

        return back();
    }
}
