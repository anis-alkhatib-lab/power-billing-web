<?php

namespace App\Http\Controllers;

use App\Actions\SaveUser;
use App\Http\Requests\SaveUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('settings/users', ['users' => User::query()->orderBy('name')->get()]);
    }

    public function create(): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('settings/user-form', ['target' => null]);
    }

    public function edit(User $user): Response
    {
        Gate::authorize('manage-settings');

        return Inertia::render('settings/user-form', ['target' => $user]);
    }

    public function store(SaveUserRequest $request, SaveUser $save): RedirectResponse
    {
        $save->handle($request->user(), $request->validated());

        return to_route('users.index');
    }

    public function update(SaveUserRequest $request, User $user, SaveUser $save): RedirectResponse
    {
        $save->handle($request->user(), $request->validated(), $user);

        return to_route('users.index');
    }
}
