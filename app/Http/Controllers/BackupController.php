<?php

namespace App\Http\Controllers;

use App\Actions\LocalBackup;
use App\Http\Requests\InspectBackupRequest;
use App\Http\Requests\RestoreBackupRequest;
use App\Models\AuditEvent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupController extends Controller
{
    public function index(Request $request, LocalBackup $backup): Response
    {
        Gate::authorize('manage-settings');
        $files = collect(File::files($backup->directory()))->filter(fn ($file) => str_starts_with($file->getFilename(), 'power-billing-') && $file->getExtension() === 'zip')->sortByDesc(fn ($file) => $file->getMTime())->map(fn ($file) => ['name' => $file->getFilename(), 'bytes' => $file->getSize(), 'created_at' => date(DATE_ATOM, $file->getMTime())])->values();
        $staged = $request->session()->get('restore_backup');

        $valid = is_array($staged) && ($staged['actor'] ?? null) === $request->user()->id && $staged['expires'] >= now()->timestamp;

        return Inertia::render('settings/backups', ['backups' => $files, 'staged' => $valid ? Arr::only($staged, ['token', 'created_at', 'customers', 'invoices', 'payments']) : null]);
    }

    public function store(Request $request, LocalBackup $backup): RedirectResponse
    {
        Gate::authorize('manage-settings');
        $path = $backup->create();
        AuditEvent::record($request->user(), 'backup.created', $request->user(), ['file' => basename($path)]);

        return back();
    }

    public function download(string $name, LocalBackup $backup): BinaryFileResponse
    {
        Gate::authorize('manage-settings');
        abort_unless(preg_match('/^power-billing-[a-f0-9-]{36}\.zip$/D', $name) === 1, 404);
        $path = $backup->directory().'/'.$name;
        abort_unless(is_file($path) && ! is_link($path), 404);

        $response = response()->download($path, $name, ['Cache-Control' => 'no-store']);
        $response->setPrivate();

        return $response;
    }

    public function inspect(InspectBackupRequest $request, LocalBackup $backup): RedirectResponse
    {
        $file = $request->file('backup');
        abort_unless($file instanceof UploadedFile, 422);
        $details = $backup->inspect($file->getPathname());
        $old = $request->session()->get('restore_backup.path');
        if (is_string($old)) {
            File::delete($old);
        }
        $request->session()->put('restore_backup', [...$details, 'actor' => $request->user()->id, 'token' => (string) Str::uuid(), 'expires' => now()->addMinutes(30)->timestamp]);

        return back();
    }

    public function restore(RestoreBackupRequest $request, LocalBackup $backup): RedirectResponse
    {
        $staged = $request->session()->get('restore_backup');
        abort_unless(is_array($staged) && ($staged['actor'] ?? null) === $request->user()->id && hash_equals($staged['token'], $request->string('token')->toString()) && $staged['expires'] >= now()->timestamp, 419);
        abort_unless(config('session.driver') === 'database'
            && (config('session.connection') ?? config('database.default')) === config('database.default')
            && config('session.table') === 'sessions', 409, __('ui.Restore requires database sessions in this workspace.'));
        $backup->restore($staged['path'], $staged['hash'], $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
