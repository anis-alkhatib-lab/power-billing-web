<?php

use App\Actions\InitializeOwner;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

Artisan::command('billing:ensure-key', function (): int {
    return filled(config('app.key')) ? 0 : $this->call('key:generate');
})->purpose('Generate an application key for a new workspace');

Artisan::command('billing:create-owner', function (InitializeOwner $initialize): int {
    if (config('billing.demo')) {
        $this->error('Owner initialization is disabled in demo mode.');

        return 1;
    }

    try {
        $owner = $initialize->handle([
            'name' => $this->ask('Owner name'),
            'username' => $this->ask('Username'),
            'password' => $this->secret('Password (at least 12 characters)'),
            'password_confirmation' => $this->secret('Confirm password'),
        ], app()->getLocale());
    } catch (ValidationException $exception) {
        foreach ($exception->errors() as $messages) {
            foreach ($messages as $message) {
                $this->error($message);
            }
        }

        return 1;
    } catch (HttpException $exception) {
        if ($exception->getStatusCode() !== 403) {
            throw $exception;
        }
        $this->error('This workspace has already been initialized.');

        return 1;
    }

    $this->info("Owner account {$owner->username} created.");

    return 0;
})->purpose('Create the first Owner from the server console');
