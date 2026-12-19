<?php

namespace App\Http\Controllers;

use App\Actions\BuildReport;
use App\Actions\Money;
use App\Http\Requests\ReportRequest;
use App\Models\Customer;
use App\Models\User;
use App\Support\Pagination;
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(ReportRequest $request, BuildReport $build): Response
    {
        $report = DB::transaction(fn () => $build->handle($request->validated(), true));
        $page = $request->integer('page', 1);
        $rows = new LengthAwarePaginator(array_slice($report['rows'], ($page - 1) * Pagination::PER_PAGE, Pagination::PER_PAGE), count($report['rows']), Pagination::PER_PAGE, $page, ['path' => route('reports.index'), 'query' => $request->query()]);
        foreach ($report['tables'] as $key => &$table) {
            $pageName = count($report['tables']) > 1 ? $key.'_page' : 'page';
            $tablePage = $request->integer($pageName, 1);
            $table['page_name'] = $pageName;
            $table['rows'] = new LengthAwarePaginator(array_slice($table['rows'], ($tablePage - 1) * Pagination::PER_PAGE, Pagination::PER_PAGE), count($table['rows']), Pagination::PER_PAGE, $tablePage, ['path' => route('reports.index'), 'query' => $request->query(), 'pageName' => $pageName]);
        }
        unset($table);

        return Inertia::render('reports/index', ['report' => [...$report, 'rows' => $rows], 'filters' => $request->validated(), 'currentWeekStart' => now()->startOfWeek(CarbonInterface::SUNDAY)->toDateString(), 'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'code', 'phone']), 'users' => User::query()->orderBy('name')->get(['id', 'name'])]);
    }

    public function export(ReportRequest $request, BuildReport $build): StreamedResponse
    {
        $filters = $request->validated();
        $report = DB::transaction(fn () => $build->handle($filters, true));

        return response()->streamDownload(function () use ($report, $filters): void {
            $file = fopen('php://output', 'w');
            if ($file === false) {
                throw new \RuntimeException('Cannot open export stream.');
            }
            fwrite($file, "\xEF\xBB\xBF");
            foreach (['from' => 'From date', 'to' => 'To date'] as $key => $label) {
                if (! empty($filters[$key])) {
                    fputcsv($file, [__('ui.'.$label), $filters[$key]], ',', '"', '');
                }
            }
            foreach ($report['tables'] as $table) {
                fputcsv($file, [__('ui.'.$table['title'])], ',', '"', '');
                fputcsv($file, array_map(fn (string $label): string => __('ui.'.$label), array_values($table['columns'])), ',', '"', '');
                foreach ($table['rows'] as $row) {
                    fputcsv($file, $this->csvValues($table['columns'], $row), ',', '"', '');
                }
                $footer = [array_key_first($table['columns']) => __('ui.Totals (all pages)'), ...$table['totals']];
                fputcsv($file, $this->csvValues($table['columns'], $footer), ',', '"', '');
                fputcsv($file, [__('ui.Rows'), count($table['rows'])], ',', '"', '');
                foreach ($table['formulas'] as $label => $formula) {
                    fputcsv($file, [__('ui.'.$label).' = '.__('ui.'.$formula)], ',', '"', '');
                }
                fputcsv($file, [], ',', '"', '');
            }
            fputcsv($file, [], ',', '"', '');
            foreach ($report['totals'] as $label => $amount) {
                fputcsv($file, [__('ui.'.$label), Money::decimal($amount)], ',', '"', '');
            }
            if (isset($report['invoiceSummary'])) {
                fputcsv($file, [], ',', '"', '');
                fputcsv($file, [__('ui.Status'), __('ui.Invoice count'), __('ui.Invoice amount')], ',', '"', '');
                foreach ($report['invoiceSummary'] as $status => $summary) {
                    fputcsv($file, [__('ui.'.$status), $summary['count'], Money::decimal($summary['total_minor'])], ',', '"', '');
                }
            }
            foreach ($report['notes'] as $note) {
                fputcsv($file, [__('ui.'.$note)], ',', '"', '');
            }
            foreach ($report['counts'] as $label => $count) {
                fputcsv($file, [__('ui.'.$label), $count], ',', '"', '');
            }
            fclose($file);
        }, 'power-billing-'.$request->string('type', 'invoices').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param array<string, string> $columns
     * @param  array<string, mixed>  $row
     * @return array<int, mixed>
     */
    private function csvValues(array $columns, array $row): array
    {
        $values = [];
        foreach ($columns as $key => $label) {
            $value = $row[$key] ?? '';
            if (str_ends_with($key, '_minor') && $value !== '') {
                $value = Money::decimal((int) $value);
            } elseif (is_string($value) && preg_match('/^[\s]*[=+\-@]/u', $value)) {
                $value = "'".$value;
            }
            $values[] = $value;
        }

        return $values;
    }
}
