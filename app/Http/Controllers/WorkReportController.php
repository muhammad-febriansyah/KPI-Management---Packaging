<?php

namespace App\Http\Controllers;

use App\Exports\WorkReportExport;
use App\Services\CurrentClientService;
use App\Services\WorkReportQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class WorkReportController extends Controller
{
    public function __invoke(Request $request, CurrentClientService $client, WorkReportQuery $workReportQuery): View|JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('work-reports', $client->get()), 403);
        [$dateFrom, $dateTo] = $this->dateFilters($request);

        $query = $workReportQuery->build($client->id(), $dateFrom, $dateTo, $this->employeeUserId($request, $client), ordered: false);

        if ($request->has('draw') || $request->expectsJson()) {
            return DataTables::query($query)
                ->filterColumn('sim_id', function (Builder $query, string $keyword): void {
                    $query->where(function (Builder $query) use ($keyword): void {
                        $query->where('employees.sim_id', 'like', "%{$keyword}%")
                            ->orWhere('employees.employee_no', 'like', "%{$keyword}%");
                    });
                })
                ->filterColumn('employee_no', fn (Builder $query, string $keyword): Builder => $query->where('employees.employee_no', 'like', "%{$keyword}%"))
                ->filterColumn('full_name', function (Builder $query, string $keyword): void {
                    $query->where('employees.full_name', 'like', "%{$keyword}%");
                })
                ->filterColumn('shift_name', function (Builder $query, string $keyword): void {
                    $query->where('shifts.name', 'like', "%{$keyword}%");
                })
                ->filterColumn('product_name', function (Builder $query, string $keyword): void {
                    $query->where('realization.product_name_snapshot', 'like', "%{$keyword}%");
                })
                ->filterColumn('qty_total', function (Builder $query, string $keyword): void {
                    $query->where('realization.total_output', 'like', "%{$keyword}%");
                })
                ->filterColumn('description', function (Builder $query, string $keyword): void {
                    $query->where('realization.report', 'like', "%{$keyword}%");
                })
                ->orderColumn('work_date', 'realization.work_date $1, realization.id $1, assignment.id asc')
                ->orderColumn('sku_snapshot', 'realization.sku_snapshot $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('duration_minutes', 'duration_minutes $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('qty', 'qty $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('po_amount', 'po_amount $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('employee_amount', 'employee_amount $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('sim_id', 'COALESCE(employees.sim_id, employees.employee_no) $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('employee_no', 'employees.employee_no $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('full_name', 'employees.full_name $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('shift_name', 'shifts.name $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('product_name', 'realization.product_name_snapshot $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('qty_total', 'realization.total_output $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->orderColumn('description', 'realization.report $1, realization.work_date desc, realization.id desc, assignment.id asc')
                ->editColumn('work_date', fn (object $row): string => $row->work_date ? date('d/m/Y', strtotime($row->work_date)) : '—')
                ->editColumn('duration_minutes', fn (object $row): string => $this->formatQuantity($row->duration_minutes))
                ->editColumn('qty_total', fn (object $row): string => $this->formatQuantity($row->qty_total))
                ->editColumn('qty', fn (object $row): string => $this->formatQuantity($row->qty))
                ->editColumn('po_amount', fn (object $row): string => $this->formatCurrency($row->po_amount))
                ->editColumn('employee_amount', fn (object $row): string => $this->formatCurrency($row->employee_amount))
                ->toJson();
        }

        return view('reports.work', ['currentClient' => $client->get(), 'user' => $request->user()]);
    }

    public function exportExcel(Request $request, CurrentClientService $client): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessMenu('work-reports', $client->get()), 403);
        [$dateFrom, $dateTo] = $this->dateFilters($request);
        $period = $dateFrom === null && $dateTo === null
            ? 'semua-periode'
            : ($dateFrom ?? 'awal').'-'.($dateTo ?? 'akhir');

        return Excel::download(
            new WorkReportExport($client->id(), $dateFrom, $dateTo, $this->employeeUserId($request, $client)),
            "hasil-pekerjaan-{$period}.xlsx",
        );
    }

    /**
     * An employee only sees their own rows; every other role sees the whole client.
     */
    private function employeeUserId(Request $request, CurrentClientService $client): ?int
    {
        return ! $request->user()->is_super_admin && $request->user()->roleCodeFor($client->get()) === 'employee'
            ? $request->user()->id
            : null;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function dateFilters(Request $request): array
    {
        $validated = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        return [$validated['date_from'] ?? null, $validated['date_to'] ?? null];
    }

    private function formatQuantity(mixed $quantity): string
    {
        if ($quantity === null || $quantity === '') {
            return '—';
        }

        $formatted = number_format((float) $quantity, 3, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }

    private function formatCurrency(mixed $amount): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }

        return 'Rp '.number_format((int) round((float) $amount), 0, ',', '.');
    }
}
