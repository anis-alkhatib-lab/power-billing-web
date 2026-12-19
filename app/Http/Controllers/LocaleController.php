<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateLocaleRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cookie;

class LocaleController extends Controller
{
    public function __invoke(UpdateLocaleRequest $request): RedirectResponse
    {
        $locale = $request->string('locale')->toString();
        if (! config('billing.demo') && ($user = $request->user())) {
            $user->locale = $locale;
            $user->save();
        }
        Cookie::queue(cookie('locale', $locale, 525600));

        return back();
    }
}
