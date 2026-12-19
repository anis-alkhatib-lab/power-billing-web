<?php

namespace App\Http\Middleware;

use App\Models\BusinessSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $settings = BusinessSetting::current();
        config(['app.timezone' => $settings->timezone]);
        date_default_timezone_set($settings->timezone);
        $preferred = $request->user()?->locale;
        $locale = config('billing.demo')
            ? $request->cookie('locale', $preferred ?? config('app.locale'))
            : ($preferred ?? $request->cookie('locale', config('app.locale')));
        app()->setLocale(in_array($locale, ['ar', 'en'], true) ? $locale : 'ar');

        return $next($request);
    }
}
