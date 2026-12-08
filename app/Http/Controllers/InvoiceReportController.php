<?php

namespace App\Http\Controllers;

use App\Exports\InvoiceReportExport;
use App\Services\CurrentClientService;
use App\Services\InvoiceReportQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Yajra\DataTables\Facades\DataTables;

class InvoiceReportController extends Controller
{
    public function index(Request $request, CurrentClientService $client, InvoiceReportQuery $report): View|JsonResponse
    {
        abort_unless($request->user()->canAccessMenu('invoice-report', $client->get()), 403);
        [$periodFrom, $periodTo] = $this->filters($request);
        $clientIds = $this->reportClientIds($request, $client);

        if ($request->has('draw') || $request->expectsJson()) {
            return DataTables::query($report->build($clientIds, $periodFrom, $periodTo, ordered: false))
                ->filterColumn('work_date', fn (Builder $query, string $keyword): Builder => $query->whereRaw("DATE_FORMAT(realization.work_date, '%d/%m/%Y') LIKE ?", ["%{$keyword}%"]))
                ->filterColumn('sku', fn (Builder $query, string $keyword): Builder => $query->where('realization.sku_snapshot', 'like', "%{$keyword}%"))
                ->filterColumn('cost_center', fn (Builder $query, string $keyword): Builder => $query->where('cost_centers.name', 'like', "%{$keyword}%"))
                ->filterColumn('shift', fn (Builder $query, string $keyword): Builder => $query->where('shifts.name', 'like', "%{$keyword}%"))
                ->filterColumn('unit', fn (Builder $query, string $keyword): Builder => $query->where('realization.unit_name_snapshot', 'like', "%{$keyword}%"))
                ->orderColumn('work_date', 'realization.work_date $1, sku asc, cost_center asc, shift asc')
                ->orderColumn('sku', 'realization.sku_snapshot $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('cost_center', 'cost_centers.name $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('shift', 'shifts.name $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('qty', 'qty $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('unit', 'unit $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('po_price', 'po_price $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->orderColumn('employee_count', 'employee_count $1, realization.work_date desc, sku asc, cost_center asc, shift asc')
                ->editColumn('work_date', fn (object $row): string => $row->work_date ? date('d/m/Y', strtotime($row->work_date)) : '—')
                ->editColumn('cost_center', fn (object $row): string => $row->cost_center ?: '—')
                ->editColumn('shift', fn (object $row): string => $row->shift ?: '—')
                ->editColumn('qty', fn (object $row): string => $this->formatQuantity($row->qty))
                ->editColumn('unit', fn (object $row): string => $row->unit ?: '—')
                ->editColumn('po_price', fn (object $row): string => $this->formatCurrency($row->po_price))
                ->editColumn('employee_count', fn (object $row): int => (int) $row->employee_count)
                ->toJson();
        }

        return view('reports.invoice', [
            'currentClient' => $client->get(),
            'availableClients' => $request->user()->is_super_admin ? $client->availableFor($request->user()) : collect(),
            'user' => $request->user(),
            'periodFrom' => $periodFrom,
            'periodTo' => $periodTo,
        ]);
    }

    public function exportExcel(Request $request, CurrentClientService $client): BinaryFileResponse
    {
        abort_unless($request->user()->canAccessMenu('invoice-report', $client->get()), 403);
        [$periodFrom, $periodTo] = $this->filters($request);
        $label = ($periodFrom ?? 'awal').'-sd-'.($periodTo ?? 'sekarang');

        return Excel::download(new InvoiceReportExport($this->reportClientIds($request, $client), $periodFrom, $periodTo), "report-invoice-{$label}.xlsx");
    }

    /**
     * Super admins see the report combined across every client they can reach — matching the
     * realization list — narrowed by the page's client filter; other roles stay on the active
     * client.
     *
     * @return array<int, int>
     */
    private function reportClientIds(Request $request, CurrentClientService $client): array
    {
        if (! $request->user()->is_super_admin) {
            return [$client->id()];
        }

        $allowedIds = $client->availableFor($request->user())->modelKeys();

        return $request->filled('client_id')
            ? array_values(array_intersect($allowedIds, [$request->integer('client_id')]))
            : $allowedIds;
    }

    /** @return array{0: ?string, 1: ?string} */
    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'period_from' => ['nullable', 'date_format:Y-m'],
            'period_to' => ['nullable', 'date_format:Y-m', 'after_or_equal:period_from'],
            'client_id' => ['nullable', 'integer'],
        ]);

        return [$validated['period_from'] ?? null, $validated['period_to'] ?? null];
    }

    private function formatQuantity(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    private function formatCurrency(mixed $value): string
    {
        return 'Rp '.number_format((int) round((float) ($value ?? 0)), 0, ',', '.');
    }
}
