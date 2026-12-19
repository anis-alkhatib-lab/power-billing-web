<?php

namespace App\Http\Controllers;

use App\Actions\TransferCsv;
use App\Http\Requests\CsvTransferRequest;
use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvTransferController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Customer::class);

        $preview = $request->session()->get('csv_preview');

        return Inertia::render('csv-transfer', ['schemas' => TransferCsv::schemas(), 'preview' => is_array($preview) ? Arr::except($preview, ['path', 'hash', 'actor']) : null, 'result' => $request->session()->get('csv_result')]);
    }

    public function preview(CsvTransferRequest $request, TransferCsv $transfer): RedirectResponse
    {
        $directory = storage_path('app/private');
        File::ensureDirectoryExists($directory);
        foreach (File::files($directory) as $temporary) {
            if (preg_match('/^csv-import-[a-f0-9-]{36}\.csv$/', $temporary->getFilename()) && $temporary->getMTime() < now()->subMinutes(15)->timestamp) {
                File::delete($temporary->getPathname());
            }
        }
        $file = $request->file('csv_file');
        abort_unless($file instanceof UploadedFile, 422);
        $type = $request->string('type')->toString();
        $details = $transfer->preview($request->user(), $type, $file);
        $old = $request->session()->get('csv_preview.path');
        if (is_string($old)) {
            File::delete($old);
        }
        $path = null;
        if ($details['errorCount'] === 0) {
            $path = $file->move($directory, 'csv-import-'.Str::uuid().'.csv')->getPathname();
        }
        $request->session()->put('csv_preview', [...$details, 'type' => $type, 'token' => (string) Str::uuid(), 'path' => $path, 'hash' => $path === null ? null : hash_file('sha256', $path), 'actor' => $request->user()->id, 'expires' => now()->addMinutes(15)->timestamp]);

        return to_route('csv-transfer.index');
    }

    public function store(CsvTransferRequest $request, TransferCsv $transfer): RedirectResponse
    {
        $file = $request->file('csv_file');
        if ($request->filled('token')) {
            $staged = $request->session()->get('csv_preview');
            if (! is_array($staged) || $staged['errorCount'] !== 0 || $staged['actor'] !== $request->user()->id || $staged['type'] !== $request->input('type') || ! hash_equals($staged['token'], $request->string('token')->toString()) || $staged['expires'] < now()->timestamp || ! is_string($staged['path']) || ! is_file($staged['path']) || ($checksum = hash_file('sha256', $staged['path'])) === false || ! hash_equals($staged['hash'], $checksum)) {
                throw ValidationException::withMessages(['token' => __('polish.Preview expired or changed. Upload the CSV again.')]);
            }
            $file = new UploadedFile($staged['path'], 'import.csv', 'text/csv', null, true);
        }
        abort_unless($file instanceof UploadedFile, 422);
        $count = $transfer->import($request->user(), $request->string('type')->toString(), $file);
        if ($request->filled('token')) {
            File::delete($file->getPathname());
            $request->session()->forget('csv_preview');
        }
        $request->session()->put('csv_result', ['type' => $request->string('type')->toString(), 'count' => $count]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('csv.Imported :count records.', ['count' => $count])]);

        return to_route('csv-transfer.index');
    }

    public function export(CsvTransferRequest $request, TransferCsv $transfer): StreamedResponse
    {
        $type = $request->string('type')->toString();

        return response()->streamDownload(function () use ($transfer, $type): void {
            $transfer->export($type);
        }, 'power-billing-'.$type.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function template(CsvTransferRequest $request): StreamedResponse
    {
        $type = $request->string('type')->toString();

        return response()->streamDownload(function () use ($type): void {
            $file = fopen('php://output', 'w');
            if ($file === false) {
                throw new \RuntimeException('Cannot open CSV stream.');
            }
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, TransferCsv::REQUIRED[$type], ',', '"', '');
            fclose($file);
        }, 'power-billing-'.$type.'-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
