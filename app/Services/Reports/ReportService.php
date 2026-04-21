<?php

namespace App\Services\Reports;

use App\Enums\SaleStatus;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\SyncOutbox;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    public function branchOverview(Branch $branch, ?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->normalizeRange($from, $to);

        $sales = Sale::query()
            ->with(['cashier', 'payments'])
            ->where('branch_id', $branch->id)
            ->whereBetween('sold_at', [$start, $end])
            ->get();

        $completedSales = $sales->where('status', SaleStatus::Completed);
        $voidedSales = $sales->where('status', SaleStatus::Voided);

        $shifts = Shift::query()
            ->with('cashier')
            ->where('branch_id', $branch->id)
            ->whereBetween('opened_at', [$start, $end])
            ->get();

        $cashMovements = CashMovement::query()
            ->where('branch_id', $branch->id)
            ->whereBetween('happened_at', [$start, $end])
            ->get();

        return [
            'range' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'summary' => [
                'sales_count' => $completedSales->count(),
                'gross_sales' => round($completedSales->sum('subtotal'), 2),
                'discount_total' => round($completedSales->sum('discount_total'), 2),
                'net_sales' => round($completedSales->sum('grand_total'), 2),
                'void_count' => $voidedSales->count(),
                'void_total' => round($voidedSales->sum('grand_total'), 2),
            ],
            'payment_breakdown' => $this->paymentBreakdown($completedSales),
            'cash_breakdown' => $cashMovements->groupBy('type')->map(fn (Collection $group) => round($group->sum('amount'), 2))->all(),
            'shifts' => $shifts->map(fn (Shift $shift) => [
                'uuid' => $shift->uuid,
                'cashier' => $shift->cashier?->name,
                'status' => $shift->status?->value,
                'opened_at' => optional($shift->opened_at)->toIso8601String(),
                'closed_at' => optional($shift->closed_at)->toIso8601String(),
                'opening_cash' => (float) $shift->opening_cash,
                'closing_cash_expected' => $shift->closing_cash_expected !== null ? (float) $shift->closing_cash_expected : null,
                'closing_cash_actual' => $shift->closing_cash_actual !== null ? (float) $shift->closing_cash_actual : null,
                'variance' => $shift->variance !== null ? (float) $shift->variance : null,
            ])->all(),
            'recent_sales' => $sales->sortByDesc('sold_at')->take(10)->map(fn (Sale $sale) => [
                'uuid' => $sale->uuid,
                'receipt_number' => $sale->receipt_number,
                'cashier' => $sale->cashier?->name,
                'status' => $sale->status?->value,
                'sold_at' => optional($sale->sold_at)->toIso8601String(),
                'grand_total' => (float) $sale->grand_total,
            ])->values()->all(),
            'sync_status' => [
                'pending' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', 'pending')->count(),
                'failed' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', 'failed')->count(),
                'sent' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', 'sent')->count(),
            ],
        ];
    }

    public function centralOverview(?string $from = null, ?string $to = null): array
    {
        [$start, $end] = $this->normalizeRange($from, $to);

        $sales = Sale::query()
            ->with(['branch', 'cashier', 'payments'])
            ->whereBetween('sold_at', [$start, $end])
            ->get();

        $completedSales = $sales->where('status', SaleStatus::Completed);
        $voidedSales = $sales->where('status', SaleStatus::Voided);
        $branches = Branch::query()->withCount('sales')->get();

        return [
            'range' => [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
            ],
            'summary' => [
                'branches' => $branches->count(),
                'sales_count' => $completedSales->count(),
                'net_sales' => round($completedSales->sum('grand_total'), 2),
                'discount_total' => round($completedSales->sum('discount_total'), 2),
                'void_total' => round($voidedSales->sum('grand_total'), 2),
            ],
            'payment_breakdown' => $this->paymentBreakdown($completedSales),
            'branch_breakdown' => $completedSales
                ->groupBy(fn (Sale $sale) => $sale->branch?->name ?? 'Tanpa Cabang')
                ->map(fn (Collection $group, string $name) => [
                    'branch' => $name,
                    'sales_count' => $group->count(),
                    'net_sales' => round($group->sum('grand_total'), 2),
                    'discount_total' => round($group->sum('discount_total'), 2),
                ])->values()->all(),
            'cashier_breakdown' => $completedSales
                ->groupBy(fn (Sale $sale) => $sale->cashier?->name ?? 'Tanpa Kasir')
                ->map(fn (Collection $group, string $name) => [
                    'cashier' => $name,
                    'sales_count' => $group->count(),
                    'net_sales' => round($group->sum('grand_total'), 2),
                ])->sortByDesc('net_sales')->values()->take(10)->all(),
            'daily_trend' => $completedSales
                ->groupBy(fn (Sale $sale) => optional($sale->sold_at)->toDateString())
                ->map(fn (Collection $group, string $date) => [
                    'date' => $date,
                    'sales_count' => $group->count(),
                    'net_sales' => round($group->sum('grand_total'), 2),
                ])->values()->all(),
            'sync_status' => $branches->map(fn (Branch $branch) => [
                'branch' => $branch->name,
                'code' => $branch->code,
                'last_synced_at' => optional($branch->last_synced_at)->toIso8601String(),
                'pending' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', 'pending')->count(),
                'failed' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', 'failed')->count(),
            ])->all(),
        ];
    }

    private function normalizeRange(?string $from, ?string $to): array
    {
        $start = $from ? Carbon::parse($from)->startOfDay() : now()->startOfDay();
        $end = $to ? Carbon::parse($to)->endOfDay() : now()->endOfDay();

        return [$start, $end];
    }

    private function paymentBreakdown(Collection $sales): array
    {
        return $sales
            ->flatMap(fn (Sale $sale) => $sale->payments)
            ->groupBy(fn (Payment $payment) => $payment->method)
            ->map(fn (Collection $group, string $method) => [
                'method' => $method,
                'amount' => round($group->sum('amount'), 2),
                'transactions' => $group->count(),
            ])->values()->all();
    }
}
