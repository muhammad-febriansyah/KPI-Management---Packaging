<?php

namespace App\Exports;

use App\Services\WorkReportQuery;
use Illuminate\Database\Query\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class WorkReportExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStrictNullComparison, WithStyles
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly int $clientId,
        private readonly ?string $dateFrom = null,
        private readonly ?string $dateTo = null,
        private readonly ?int $employeeUserId = null,
    ) {}

    public function query(): Builder
    {
        return app(WorkReportQuery::class)->build($this->clientId, $this->dateFrom, $this->dateTo, $this->employeeUserId);
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return [
            'No', 'Tanggal pekerjaan', 'ID Karyawan', 'SIM ID', 'Nama lengkap', 'Shift', 'SKU',
            'Produk', 'Durasi kerja (menit)', 'Qty total', 'Qty', 'Harga PO', 'Harga borongan', 'Deskripsi',
        ];
    }

    /** @return array<int, mixed> */
    public function map(mixed $row): array
    {
        return [
            ++$this->rowNumber,
            $row->work_date ? date('d/m/Y', strtotime($row->work_date)) : '—',
            $row->employee_no,
            $row->sim_id ?: '—',
            $row->full_name,
            $row->shift_name,
            $row->sku_snapshot ?: '—',
            $row->product_name ?: '—',
            $row->duration_minutes === null ? null : (int) $row->duration_minutes,
            $row->qty_total === null ? null : (float) $row->qty_total,
            $row->qty === null ? null : round((float) $row->qty, 3),
            $row->po_amount === null ? null : round((float) $row->po_amount),
            $row->employee_amount === null ? null : round((float) $row->employee_amount),
            $row->description ?: '—',
        ];
    }

    /** @return array<int, mixed> */
    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:N1');
        $sheet->getStyle('A1:N1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $currencyFormat = '[$Rp-421] #,##0;[Red]-[$Rp-421] #,##0';
        $sheet->getStyle('L2:M'.$sheet->getHighestRow())->getNumberFormat()->setFormatCode($currencyFormat);

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ],
        ];
    }
}
