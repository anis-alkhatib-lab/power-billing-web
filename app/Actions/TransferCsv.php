<?php

namespace App\Actions;

use App\Http\Requests\SaveCustomerRequest;
use App\Http\Requests\SaveInvoiceRequest;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TransferCsv
{
    public const REQUIRED = [
        'customers' => ['name', 'address', 'subscribed_amperes', 'discount', 'discount_type'],
        'invoices' => ['customer_code', 'period_start', 'period_end', 'current_reading'],
    ];

    public const OPTIONAL = [
        'customers' => ['category', 'service_started_on', 'opening_reading', 'opening_reading_on', 'phone', 'area', 'meter_reference', 'shop_name', 'notes', 'energy_rate', 'ampere_rate'],
        'invoices' => ['billing_cycle', 'reading_on'],
    ];

    private const METADATA = [
        'customers' => ['id', 'code', 'status'],
        'invoices' => ['id', 'number', 'status', 'customer_name', 'previous_reading', 'consumption', 'subscribed_amperes', 'energy_rate', 'ampere_rate', 'discount_type', 'discount', 'energy_charge', 'subscription_charge', 'discount_amount', 'total', 'currency', 'issued_at', 'due_on'],
    ];

    public function __construct(private SaveCustomer $customers, private SaveInvoice $invoices) {}

    /** @return array<string, array<string, list<array{name: string, description: string}>>> */
    public static function schemas(): array
    {
        $schemas = [];
        foreach (self::REQUIRED as $type => $columns) {
            $schemas[$type] = [
                'required' => array_map(fn (string $name): array => ['name' => $name, 'description' => __('csv.field.'.$name)], $columns),
                'optional' => array_map(fn (string $name): array => ['name' => $name, 'description' => __('csv.field.'.$name)], self::OPTIONAL[$type]),
            ];
        }

        return $schemas;
    }

    /** @return list<array{record: int, data: array<string, string>}> */
    private function readRows(string $type, UploadedFile $upload): array
    {
        $file = fopen($upload->getPathname(), 'r');
        if ($file === false) {
            throw ValidationException::withMessages(['csv_file' => __('csv.Cannot read the CSV file.')]);
        }

        try {
            $header = fgetcsv($file, null, ',', '"', '');
            if ($header === false) {
                throw ValidationException::withMessages(['csv_file' => __('csv.The CSV file is empty.')]);
            }
            $header = array_map(fn (?string $value): string => trim((string) $value), $header);
            $header[0] = ltrim($header[0], "\xEF\xBB\xBF");
            $missing = array_diff(self::REQUIRED[$type], $header);
            if ($missing !== []) {
                throw ValidationException::withMessages(['csv_file' => __('csv.Missing required columns: :columns.', ['columns' => implode(', ', $missing)])]);
            }
            $unknown = array_diff($header, [...self::REQUIRED[$type], ...self::OPTIONAL[$type], ...self::METADATA[$type]]);
            if ($unknown !== [] || count($header) !== count(array_unique($header))) {
                throw ValidationException::withMessages(['csv_file' => __('csv.Use unique supported column names from the template.')]);
            }
            $rows = [];
            $record = 1;
            while (($values = fgetcsv($file, null, ',', '"', '')) !== false) {
                $record++;
                if ($values === [null]) {
                    continue;
                }
                if (count($values) !== count($header)) {
                    throw $this->rowError($record, __('csv.The number of values does not match the header.'));
                }
                foreach ($values as &$value) {
                    $value = trim((string) $value);
                    if (! mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
                        throw $this->rowError($record, __('csv.Save the file as UTF-8 CSV.'));
                    }
                    if (str_starts_with($value, "'") && preg_match('/^\s*[=+\-@]/u', substr($value, 1))) {
                        $value = substr($value, 1);
                    }
                }
                unset($value);
                $rows[] = ['record' => $record, 'data' => array_combine($header, $values)];
                if (count($rows) > 5000) {
                    throw ValidationException::withMessages(['csv_file' => __('csv.Import at most 5000 records per file.')]);
                }
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['csv_file' => __('csv.Add at least one data row below the header.')]);
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    public function import(User $actor, string $type, UploadedFile $upload): int
    {
        $rows = $this->readRows($type, $upload);

        return DB::transaction(function () use ($rows, $actor, $type): int {
            foreach ($rows as $row) {
                try {
                    if ($type === 'customers') {
                        $this->importCustomer($actor, $row['data']);
                    } else {
                        $this->importInvoice($actor, $row['data']);
                    }
                } catch (ValidationException $exception) {
                    $messages = array_merge(...array_values($exception->errors()));
                    throw $this->rowError($row['record'], implode(' ', $messages));
                }
            }

            return count($rows);
        }, 3);
    }

    /** @return array{count: int, errorCount: int, errors: list<string>, sample: list<array{record: int, data: array<string, mixed>}>} */
    public function preview(User $actor, string $type, UploadedFile $upload): array
    {
        $rows = $this->readRows($type, $upload);
        $sample = [];
        $errors = [];
        $errorCount = 0;
        DB::beginTransaction();
        try {
            foreach ($rows as $row) {
                try {
                    $record = $type === 'customers'
                        ? $this->importCustomer($actor, $row['data'])
                        : $this->importInvoice($actor, $row['data']);
                    if (count($sample) < 10) {
                        $sample[] = ['record' => $row['record'], 'data' => $record instanceof Customer
                            ? $record->only(['name', 'address', 'amperes', 'discount_value', 'discount_type', 'opening_reading', 'category', 'status'])
                            : [...$record->only(['billing_cycle', 'period_start', 'period_end', 'total_minor', 'status']), 'customer_code' => $record->customer_snapshot['code'], 'current_reading' => $record->calculation['current_reading']]];
                    }
                } catch (ValidationException $exception) {
                    $errorCount++;
                    if (count($errors) < 20) {
                        $errors[] = __('csv.CSV record :record: :message', ['record' => $row['record'], 'message' => implode(' ', array_merge(...array_values($exception->errors())))]);
                    }
                }
            }
        } finally {
            DB::rollBack();
        }

        return ['count' => count($rows), 'errorCount' => $errorCount, 'errors' => $errors, 'sample' => $sample];
    }

    /** @param array<string, string> $row */
    private function importCustomer(User $actor, array $row): Customer
    {
        $data = [
            'name' => $row['name'], 'address' => $row['address'], 'amperes' => $row['subscribed_amperes'],
            'discount_value' => $row['discount'], 'discount_type' => $row['discount_type'], 'status' => 'active',
            'category' => $this->optionalValue($row, 'category', 'household'),
            'opening_reading' => $this->optionalValue($row, 'opening_reading', '0'),
        ];
        foreach (array_diff(self::OPTIONAL['customers'], ['category', 'opening_reading']) as $field) {
            $data[$field] = $this->optionalValue($row, $field);
        }
        $data = Validator::make($data, SaveCustomerRequest::dataRules($data, false))->validate();

        return $this->customers->handle($actor, $data);
    }

    /** @param array<string, string> $row */
    private function importInvoice(User $actor, array $row): Invoice
    {
        $customer = Customer::query()->where('code', $row['customer_code'])->first();
        if ($customer === null) {
            throw ValidationException::withMessages(['customer_code' => __('csv.Customer code :code was not found.', ['code' => $row['customer_code']])]);
        }
        $data = [
            'customer_id' => $customer->id,
            'period_start' => $row['period_start'], 'period_end' => $row['period_end'], 'current_reading' => $row['current_reading'],
            'billing_cycle' => $this->optionalValue($row, 'billing_cycle', 'weekly'),
            'reading_on' => $this->optionalValue($row, 'reading_on', $row['period_end']),
        ];
        Validator::make($data, SaveInvoiceRequest::dataRules())->validate();

        return $this->invoices->handle($actor, $data);
    }

    /** @param array<string, string> $row */
    private function optionalValue(array $row, string $field, ?string $default = null): ?string
    {
        return isset($row[$field]) && $row[$field] !== '' ? $row[$field] : $default;
    }

    private function rowError(int $record, string $message): ValidationException
    {
        return ValidationException::withMessages(['csv_file' => __('csv.CSV record :record: :message', ['record' => $record, 'message' => $message])]);
    }

    public function export(string $type): void
    {
        $file = fopen('php://output', 'w');
        if ($file === false) {
            throw new \RuntimeException('Cannot open CSV stream.');
        }
        try {
            fwrite($file, "\xEF\xBB\xBF");
            $columns = [...self::REQUIRED[$type], ...self::OPTIONAL[$type], ...self::METADATA[$type]];
            fputcsv($file, $columns, ',', '"', '');
            DB::transaction(function () use ($file, $type, $columns): void {
                $records = $type === 'customers' ? Customer::query()->lazyById() : Invoice::query()->lazyById();
                foreach ($records as $record) {
                    $row = $record instanceof Customer ? $record->attributesToArray() : $this->invoiceRow($record);
                    if ($record instanceof Customer) {
                        $row['subscribed_amperes'] = $record->amperes;
                        $row['discount'] = $record->discount_value;
                    }
                    $values = array_map(function (string $column) use ($row): string {
                        $value = (string) ($row[$column] ?? '');

                        return preg_match('/^\s*[=+\-@]/u', $value) ? "'".$value : $value;
                    }, $columns);
                    fputcsv($file, $values, ',', '"', '');
                }
            });
        } finally {
            fclose($file);
        }
    }

    /** @return array<string, mixed> */
    private function invoiceRow(Invoice $invoice): array
    {
        $c = $invoice->calculation;

        return [
            ...$invoice->only(['id', 'number', 'status', 'billing_cycle', 'period_start', 'period_end', 'reading_on', 'issued_at', 'due_on']),
            ...$c,
            'customer_code' => $invoice->customer_snapshot['code'], 'customer_name' => $invoice->customer_snapshot['name'],
            'subscribed_amperes' => $c['amperes'], 'discount' => $c['discount_value'], 'currency' => 'SYP',
            'energy_charge' => Money::decimal($c['energy_minor']), 'subscription_charge' => Money::decimal($c['subscription_minor']),
            'discount_amount' => Money::decimal($c['discount_minor']), 'total' => Money::decimal($invoice->total_minor),
        ];
    }
}
