<?php

namespace App\Exports;

use App\Models\Client;
use App\Models\Unit;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductTemplateExport implements FromArray, ShouldAutoSize, WithColumnFormatting, WithEvents, WithHeadings, WithStyles
{
    public function __construct(
        private readonly Client $client,
        private readonly ?Unit $unit,
    ) {}

    /** @return array<int, array<int, mixed>> */
    public function array(): array
    {
        return [[
            $this->client->code,
            'SKU-CONTOH-001',
            'Nama Produk Contoh',
            $this->unit?->code ?? 'SATUAN-001',
            0,
            0,
            0,
            'active',
        ]];
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['Client Code *', 'SKU', 'Nama Produk', 'Kode Satuan', 'Harga PO', 'Tarif Karyawan', 'Output per Jam', 'Status'];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return ['A' => NumberFormat::FORMAT_TEXT, 'B' => NumberFormat::FORMAT_TEXT, 'D' => NumberFormat::FORMAT_TEXT];
    }

    /** @return array<int, mixed> */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2563EB']]],
            2 => ['font' => ['italic' => true, 'color' => ['rgb' => '94A3B8']]],
        ];
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        $notes = [
            'A1' => 'Wajib diisi dengan Client Code dari menu Master Data > Client.',
            'B1' => 'Wajib. SKU menjadi kunci unik per client; jika sudah ada, data produk diperbarui.',
            'C1' => 'Wajib diisi dengan nama produk.',
            'D1' => 'Wajib diisi dengan kode satuan aktif pada client terkait.',
            'E1' => 'Nominal. Titik untuk ribuan, koma untuk desimal. Contoh: 15000, 15.000, atau 15.000,5.',
            'F1' => 'Nominal. Titik untuk ribuan, koma untuk desimal. Contoh: 550 atau 550,75.',
            'G1' => 'Bilangan bulat. Contoh: 120.',
            'H1' => 'Isi active atau inactive.',
        ];

        return [
            AfterSheet::class => function (AfterSheet $event) use ($notes): void {
                $event->sheet->getDelegate()->freezePane('A2');
                foreach ($notes as $cell => $note) {
                    $event->sheet->getDelegate()->getComment($cell)->getText()->createTextRun($note);
                }
            },
        ];
    }
}
