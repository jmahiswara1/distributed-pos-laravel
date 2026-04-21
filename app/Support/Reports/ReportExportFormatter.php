<?php

namespace App\Support\Reports;

use Carbon\Exceptions\Exception as CarbonException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ReportExportFormatter
{
    public function viewData(string $title, array $report): array
    {
        return [
            'title' => $this->presentTitle($title),
            'generatedAt' => now()->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'periodLabel' => $this->periodLabel($report['range'] ?? []),
            'summaryRows' => $this->formatKeyValueRows($report['summary'] ?? [], true),
            'sections' => $this->buildDisplaySections($report),
        ];
    }

    public function workbookSheets(string $title, array $report): array
    {
        $sheets = [[
            'name' => 'Ringkasan',
            'rows' => $this->summarySheetRows($title, $report),
        ]];

        foreach ($this->sectionDefinitions() as $key => $label) {
            $data = $report[$key] ?? [];

            if (empty($data)) {
                continue;
            }

            $sheet = $this->buildWorkbookSheet($label, $data);

            if ($sheet !== null) {
                $sheets[] = $sheet;
            }
        }

        return $sheets;
    }

    private function buildDisplaySections(array $report): array
    {
        $sections = [];

        foreach ($this->sectionDefinitions() as $key => $label) {
            $data = $report[$key] ?? [];

            if (empty($data)) {
                continue;
            }

            $section = $this->buildDisplaySection($label, $data);

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        return $sections;
    }

    private function buildDisplaySection(string $label, mixed $data): ?array
    {
        if (! is_array($data)) {
            return null;
        }

        if ($this->isAssociative($data)) {
            return [
                'label' => $label,
                'type' => 'key_value',
                'rows' => $this->formatKeyValueRows($data, true),
            ];
        }

        $firstRow = $data[0] ?? null;

        if (is_array($firstRow)) {
            $columns = array_keys($firstRow);

            return [
                'label' => $label,
                'type' => 'table',
                'columns' => array_map(fn (string $column) => $this->presentLabel($column), $columns),
                'rows' => array_map(function (array $row) use ($columns): array {
                    return array_map(
                        fn (string $column) => $this->formatDisplayValue($column, $row[$column] ?? null),
                        $columns
                    );
                }, $data),
            ];
        }

        return [
            'label' => $label,
            'type' => 'table',
            'columns' => ['Nilai'],
            'rows' => array_map(
                fn (mixed $value) => [$this->formatDisplayValue('value', $value)],
                $data
            ),
        ];
    }

    private function buildWorkbookSheet(string $label, mixed $data): ?array
    {
        if (! is_array($data)) {
            return null;
        }

        if ($this->isAssociative($data)) {
            return [
                'name' => $label,
                'rows' => array_merge(
                    [['Label', 'Value']],
                    $this->formatKeyValueRows($data, false)
                ),
            ];
        }

        $firstRow = $data[0] ?? null;

        if (is_array($firstRow)) {
            $columns = array_keys($firstRow);
            $rows = [array_map(fn (string $column) => $this->presentLabel($column), $columns)];

            foreach ($data as $row) {
                $rows[] = array_map(
                    fn (string $column) => $this->formatWorkbookValue($column, $row[$column] ?? null),
                    $columns
                );
            }

            return [
                'name' => $label,
                'rows' => $rows,
            ];
        }

        return [
            'name' => $label,
            'rows' => array_merge(
                [['Nilai']],
                array_map(
                    fn (mixed $value) => [$this->formatWorkbookValue('value', $value)],
                    $data
                )
            ),
        ];
    }

    private function summarySheetRows(string $title, array $report): array
    {
        $rows = [
            ['Laporan', $this->presentTitle($title)],
            ['Dibuat Pada', now()->timezone(config('app.timezone'))->format('Y-m-d H:i:s')],
        ];

        if (! empty($report['range']['from'])) {
            $rows[] = ['Periode Mulai', $this->formatWorkbookValue('from', $report['range']['from'])];
        }

        if (! empty($report['range']['to'])) {
            $rows[] = ['Periode Selesai', $this->formatWorkbookValue('to', $report['range']['to'])];
        }

        $rows[] = [];
        $rows[] = ['Metric', 'Value'];

        foreach ($this->formatKeyValueRows($report['summary'] ?? [], false) as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    private function formatKeyValueRows(array $data, bool $forDisplay): array
    {
        $rows = [];

        foreach ($data as $key => $value) {
            $rows[] = [
                $this->presentLabel((string) $key),
                $forDisplay
                    ? $this->formatDisplayValue((string) $key, $value)
                    : $this->formatWorkbookValue((string) $key, $value),
            ];
        }

        return $rows;
    }

    private function formatDisplayValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '-';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if (is_numeric($value)) {
            return $this->isMoneyField($field)
                ? 'Rp '.$this->formatNumber((float) $value)
                : $this->formatNumber((float) $value, $this->isCountField($field) ? 0 : null);
        }

        if (is_string($value) && $this->looksLikeDateField($field)) {
            $formatted = $this->formatDateString($value, $field === 'date' ? 'd/m/Y' : 'd/m/Y H:i');

            if ($formatted !== null) {
                return $formatted;
            }
        }

        if (is_string($value) && in_array($field, ['status', 'method', 'type'], true)) {
            return (string) Str::of($value)->replace(['_', '-'], ' ')->title();
        }

        return (string) $value;
    }

    private function formatWorkbookValue(string $field, mixed $value): mixed
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Ya' : 'Tidak';
        }

        if ($this->looksLikeDateField($field) && is_string($value)) {
            $format = $field === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';

            return $this->formatDateString($value, $format) ?? $value;
        }

        return $value;
    }

    private function formatDateString(string $value, string $format): ?string
    {
        try {
            return Carbon::parse($value)->timezone(config('app.timezone'))->format($format);
        } catch (CarbonException) {
            return null;
        }
    }

    private function presentTitle(string $title): string
    {
        return (string) Str::of($title)->replace('-', ' ')->title();
    }

    private function presentLabel(string $key): string
    {
        return match ($key) {
            'sales_count' => 'Jumlah Transaksi',
            'gross_sales' => 'Gross Sales',
            'discount_total' => 'Total Diskon',
            'net_sales' => 'Net Sales',
            'void_count' => 'Jumlah Void',
            'void_total' => 'Total Void',
            'branches' => 'Jumlah Cabang',
            'transactions' => 'Jumlah Pembayaran',
            'opening_cash' => 'Saldo Awal',
            'closing_cash_expected' => 'Kas Seharusnya',
            'closing_cash_actual' => 'Kas Aktual',
            'last_synced_at' => 'Sinkron Terakhir',
            'opened_at' => 'Dibuka',
            'closed_at' => 'Ditutup',
            'sold_at' => 'Waktu Transaksi',
            'receipt_number' => 'Nomor Struk',
            'grand_total' => 'Grand Total',
            default => (string) Str::of($key)->replace('_', ' ')->title(),
        };
    }

    private function periodLabel(array $range): ?string
    {
        $from = $range['from'] ?? null;
        $to = $range['to'] ?? null;

        if (! $from && ! $to) {
            return null;
        }

        $fromLabel = $from ? $this->formatDateString((string) $from, 'd/m/Y') ?? $from : '-';
        $toLabel = $to ? $this->formatDateString((string) $to, 'd/m/Y') ?? $to : '-';

        return $fromLabel.' s/d '.$toLabel;
    }

    private function sectionDefinitions(): array
    {
        return [
            'payment_breakdown' => 'Metode Bayar',
            'cash_breakdown' => 'Arus Kas',
            'branch_breakdown' => 'Per Cabang',
            'cashier_breakdown' => 'Per Kasir',
            'daily_trend' => 'Tren Harian',
            'sync_status' => 'Status Sinkronisasi',
            'recent_sales' => 'Transaksi Terbaru',
            'shifts' => 'Shift',
        ];
    }

    private function isAssociative(array $data): bool
    {
        return ! array_is_list($data);
    }

    private function isMoneyField(string $field): bool
    {
        $moneyFields = [
            'amount',
            'subtotal',
            'discount_total',
            'net_sales',
            'gross_sales',
            'grand_total',
            'void_total',
            'opening_cash',
            'closing_cash_expected',
            'closing_cash_actual',
            'variance',
        ];

        return in_array($field, $moneyFields, true)
            || Str::endsWith($field, ['_total', '_sales', '_cash']);
    }

    private function isCountField(string $field): bool
    {
        return in_array($field, ['sales_count', 'void_count', 'branches', 'transactions', 'pending', 'failed', 'sent'], true)
            || Str::endsWith($field, '_count');
    }

    private function looksLikeDateField(string $field): bool
    {
        return $field === 'date' || Str::endsWith($field, '_at') || in_array($field, ['from', 'to'], true);
    }

    private function formatNumber(float $value, ?int $forcedDecimals = null): string
    {
        $decimals = $forcedDecimals ?? ($value === floor($value) ? 0 : 2);

        return number_format($value, $decimals, ',', '.');
    }
}
