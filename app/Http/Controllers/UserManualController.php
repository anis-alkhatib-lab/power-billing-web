<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class UserManualController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): Response
    {
        return Inertia::render('user-manual', ['manual' => trans('manual')]);
    }
}
