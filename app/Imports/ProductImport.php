<?php

namespace App\Imports;

use App\Models\Client;
use App\Models\Product;
use App\Models\Scopes\ClientScope;
use App\Models\Unit;
use App\Services\CurrentClientService;
use App\Services\IndonesianNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ProductImport implements SkipsEmptyRows, ToCollection, WithHeadingRow
{
    /** @var array<int, array{row: int, errors: array<int, string>}> */
    public array $failures = [];

    public int $imported = 0;

    /** @param array<int, int> $allowedClientIds */
    public function __construct(
        private readonly int $currentClientId,
        private readonly array $allowedClientIds,
    ) {}

    public function collection(Collection $rows): void
    {
        DB::transaction(function () use ($rows): void {
            $clients = Client::query()
                ->active()
                ->whereIn('id', $this->allowedClientIds)
                ->get()
                ->keyBy(fn (Client $client): string => mb_strtolower($client->code));
            $units = $this->unitMap();
            $existingSkus = Product::query()
                ->withoutGlobalScope(ClientScope::class)
                ->whereIn('client_id', $this->allowedClientIds)
                ->get(['client_id', 'sku'])
                ->mapWithKeys(fn (Product $product): array => [$product->client_id.'|'.mb_strtolower((string) $product->sku) => true])
                ->all();
            $seenProducts = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $data = $this->normalizeRow($row->toArray());
                $validator = Validator::make($data, [
                    'client_code' => ['required', 'string', 'max:50'],
                    'sku' => ['required', 'string', 'max:100'],
                    'name' => ['required', 'string', 'max:180'],
                    'unit_code' => ['required', 'string', 'max:30'],
                    'po_price' => ['nullable', 'numeric', 'min:0'],
                    'employee_rate' => ['nullable', 'numeric', 'min:0'],
                    'estimated_output_per_hour' => ['nullable', 'integer', 'min:0'],
                    'status' => ['nullable', Rule::in(['active', 'inactive'])],
                ], [
                    'po_price.numeric' => 'Harga PO harus berupa angka. Titik untuk ribuan, koma untuk desimal. Contoh: 15.000 atau 15.000,5.',
                    'employee_rate.numeric' => 'Tarif Karyawan harus berupa angka. Titik untuk ribuan, koma untuk desimal. Contoh: 550,75.',
                ], [
                    'client_code' => 'Client Code', 'sku' => 'SKU', 'name' => 'Nama Produk',
                    'unit_code' => 'Kode Satuan', 'po_price' => 'Harga PO',
                    'employee_rate' => 'Tarif Karyawan', 'estimated_output_per_hour' => 'Output per Jam',
                    'status' => 'Status',
                ]);

                if ($validator->fails()) {
                    $this->addFailure($rowNumber, $validator->errors()->all());

                    continue;
                }

                $client = $clients->get(mb_strtolower($data['client_code']));

                if (! $client) {
                    $this->addFailure($rowNumber, [sprintf('Client dengan kode "%s" tidak ditemukan atau tidak dapat diakses.', $data['client_code'] ?: $this->currentClientId)]);

                    continue;
                }

                $productKey = $client->id.'|'.mb_strtolower($data['sku']);
                if (isset($seenProducts[$productKey])) {
                    $this->addFailure($rowNumber, [sprintf('SKU "%s" duplikat pada file import (baris %d).', $data['sku'], $seenProducts[$productKey])]);

                    continue;
                }
                $seenProducts[$productKey] = $rowNumber;

                if (isset($existingSkus[$productKey])) {
                    $this->addFailure($rowNumber, [sprintf('SKU "%s" sudah terdaftar pada client ini.', $data['sku'])]);

                    continue;
                }

                $unitCode = mb_strtolower($data['unit_code']);
                $unit = $units[$client->id.'|'.$unitCode] ?? $units['*|'.$unitCode] ?? null;
                if (! $unit) {
                    $this->addFailure($rowNumber, [sprintf('Kode satuan "%s" tidak ditemukan atau nonaktif.', $data['unit_code'])]);

                    continue;
                }

                $payload = [
                    'client_id' => $client->id,
                    'sku' => $data['sku'],
                    'name' => $data['name'],
                    'unit_id' => $unit->id,
                    'po_price' => $data['po_price'] ?? 0,
                    'employee_rate' => $data['employee_rate'] ?? 0,
                    'estimated_output_per_hour' => $data['estimated_output_per_hour'],
                    'status' => $data['status'] ?: 'active',
                ];

                app(CurrentClientService::class)->runAs($client, function () use ($payload): void {
                    Product::query()->create($payload);
                });

                $this->imported++;
            }
        });
    }

    /** @return array<string, Unit> */
    private function unitMap(): array
    {
        return Unit::query()
            ->withoutGlobalScope(ClientScope::class)
            ->active()
            ->get()
            ->mapWithKeys(function (Unit $unit): array {
                $code = mb_strtolower((string) $unit->code);

                return [$unit->client_id.'|'.$code => $unit, '*|'.$code => $unit];
            })
            ->all();
    }

    /** @param array<string, mixed> $data */
    private function normalizeRow(array $data): array
    {
        return [
            'client_code' => $this->normalizeCode($data['client_code'] ?? $data['kode_client'] ?? null),
            'sku' => $this->normalizeCode($data['sku'] ?? $data['kode_produk'] ?? null),
            'name' => trim((string) ($data['name'] ?? $data['nama_produk'] ?? '')),
            'unit_code' => $this->normalizeCode($data['unit_code'] ?? $data['kode_satuan'] ?? null),
            'po_price' => IndonesianNumber::parse($data['po_price'] ?? $data['harga_po'] ?? null),
            'employee_rate' => IndonesianNumber::parse($data['employee_rate'] ?? $data['tarif_karyawan'] ?? null),
            'estimated_output_per_hour' => IndonesianNumber::parse($data['estimated_output_per_hour'] ?? $data['output_per_jam'] ?? null),
            'status' => trim((string) ($data['status'] ?? '')) ?: null,
        ];
    }

    private function normalizeCode(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /** @param array<int, string> $errors */
    private function addFailure(int $row, array $errors): void
    {
        $this->failures[] = ['row' => $row, 'errors' => $errors];
    }
}
