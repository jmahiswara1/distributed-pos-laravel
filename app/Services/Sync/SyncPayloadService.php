<?php

namespace App\Services\Sync;

use App\Models\Barcode;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\Terminal;
use App\Models\User;

class SyncPayloadService
{
    public function branch(Branch $branch): array
    {
        return [
            'uuid' => $branch->uuid,
            'code' => $branch->code,
            'name' => $branch->name,
            'location' => $branch->location,
            'central_api_url' => $branch->central_api_url,
            'sync_token' => $branch->sync_token,
            'is_active' => $branch->is_active,
            'updated_at' => optional($branch->updated_at)->toIso8601String(),
            'version' => $branch->version,
            'origin_instance_id' => $branch->origin_instance_id,
        ];
    }

    public function terminal(Terminal $terminal): array
    {
        return [
            'uuid' => $terminal->uuid,
            'branch_uuid' => optional($terminal->branch)->uuid,
            'code' => $terminal->code,
            'name' => $terminal->name,
            'device_name' => $terminal->device_name,
            'is_active' => $terminal->is_active,
            'updated_at' => optional($terminal->updated_at)->toIso8601String(),
            'version' => $terminal->version,
            'origin_instance_id' => $terminal->origin_instance_id,
        ];
    }

    public function user(User $user): array
    {
        return [
            'uuid' => $user->uuid,
            'branch_uuid' => optional($user->branch)->uuid,
            'name' => $user->name,
            'email' => $user->email,
            'password' => $user->getAuthPassword(),
            'role' => $user->role?->value,
            'is_active' => $user->is_active,
            'updated_at' => optional($user->updated_at)->toIso8601String(),
            'version' => $user->version,
            'origin_instance_id' => $user->origin_instance_id,
        ];
    }

    public function category(Category $category): array
    {
        return [
            'uuid' => $category->uuid,
            'branch_uuid' => optional($category->branch)->uuid,
            'code' => $category->code,
            'name' => $category->name,
            'description' => $category->description,
            'is_active' => $category->is_active,
            'updated_at' => optional($category->updated_at)->toIso8601String(),
            'version' => $category->version,
            'origin_instance_id' => $category->origin_instance_id,
        ];
    }

    public function product(Product $product): array
    {
        $product->loadMissing(['branch', 'category', 'barcodes', 'prices']);

        return [
            'uuid' => $product->uuid,
            'branch_uuid' => optional($product->branch)->uuid,
            'category_uuid' => optional($product->category)->uuid,
            'sku' => $product->sku,
            'name' => $product->name,
            'description' => $product->description,
            'unit' => $product->unit,
            'base_price' => (float) $product->base_price,
            'cost_price' => (float) $product->cost_price,
            'status' => $product->status,
            'track_stock' => $product->track_stock,
            'metadata' => $product->metadata,
            'barcodes' => $product->barcodes->map(fn (Barcode $barcode) => [
                'uuid' => $barcode->uuid,
                'code' => $barcode->code,
                'is_primary' => $barcode->is_primary,
            ])->all(),
            'prices' => $product->prices->map(fn ($price) => [
                'uuid' => $price->uuid,
                'branch_uuid' => optional($price->branch)->uuid,
                'price_type' => $price->price_type,
                'amount' => (float) $price->amount,
                'starts_at' => optional($price->starts_at)->toIso8601String(),
                'ends_at' => optional($price->ends_at)->toIso8601String(),
                'is_active' => $price->is_active,
            ])->all(),
            'updated_at' => optional($product->updated_at)->toIso8601String(),
            'version' => $product->version,
            'origin_instance_id' => $product->origin_instance_id,
        ];
    }

    public function shift(Shift $shift): array
    {
        $shift->loadMissing(['branch', 'terminal', 'cashier']);

        return [
            'uuid' => $shift->uuid,
            'branch_uuid' => optional($shift->branch)->uuid,
            'terminal_uuid' => optional($shift->terminal)->uuid,
            'cashier_uuid' => optional($shift->cashier)->uuid,
            'status' => $shift->status?->value,
            'opened_at' => optional($shift->opened_at)->toIso8601String(),
            'opening_cash' => (float) $shift->opening_cash,
            'closed_at' => optional($shift->closed_at)->toIso8601String(),
            'closing_cash_expected' => $shift->closing_cash_expected !== null ? (float) $shift->closing_cash_expected : null,
            'closing_cash_actual' => $shift->closing_cash_actual !== null ? (float) $shift->closing_cash_actual : null,
            'variance' => $shift->variance !== null ? (float) $shift->variance : null,
            'notes' => $shift->notes,
            'updated_at' => optional($shift->updated_at)->toIso8601String(),
            'version' => $shift->version,
            'origin_instance_id' => $shift->origin_instance_id,
        ];
    }

    public function cashMovement(CashMovement $movement): array
    {
        $movement->loadMissing(['branch', 'shift', 'cashier']);

        return [
            'uuid' => $movement->uuid,
            'branch_uuid' => optional($movement->branch)->uuid,
            'shift_uuid' => optional($movement->shift)->uuid,
            'cashier_uuid' => optional($movement->cashier)->uuid,
            'type' => $movement->type,
            'amount' => (float) $movement->amount,
            'note' => $movement->note,
            'happened_at' => optional($movement->happened_at)->toIso8601String(),
            'updated_at' => optional($movement->updated_at)->toIso8601String(),
            'version' => $movement->version,
            'origin_instance_id' => $movement->origin_instance_id,
        ];
    }

    public function stockMovement(StockMovement $movement): array
    {
        $movement->loadMissing(['branch', 'product', 'sale', 'performer']);

        return [
            'uuid' => $movement->uuid,
            'branch_uuid' => optional($movement->branch)->uuid,
            'product_uuid' => optional($movement->product)->uuid,
            'sale_uuid' => optional($movement->sale)->uuid,
            'performed_by_uuid' => optional($movement->performer)->uuid,
            'type' => $movement->type,
            'quantity' => (float) $movement->quantity,
            'note' => $movement->note,
            'moved_at' => optional($movement->moved_at)->toIso8601String(),
            'payload' => $movement->payload,
            'updated_at' => optional($movement->updated_at)->toIso8601String(),
            'version' => $movement->version,
            'origin_instance_id' => $movement->origin_instance_id,
        ];
    }

    public function sale(Sale $sale): array
    {
        $sale->loadMissing(['branch', 'terminal', 'cashier', 'shift', 'items.product', 'payments']);

        return [
            'uuid' => $sale->uuid,
            'branch_uuid' => optional($sale->branch)->uuid,
            'terminal_uuid' => optional($sale->terminal)->uuid,
            'cashier_uuid' => optional($sale->cashier)->uuid,
            'shift_uuid' => optional($sale->shift)->uuid,
            'receipt_number' => $sale->receipt_number,
            'subtotal' => (float) $sale->subtotal,
            'discount_total' => (float) $sale->discount_total,
            'tax_total' => (float) $sale->tax_total,
            'grand_total' => (float) $sale->grand_total,
            'payment_total' => (float) $sale->payment_total,
            'change_total' => (float) $sale->change_total,
            'item_count' => $sale->item_count,
            'sold_at' => optional($sale->sold_at)->toIso8601String(),
            'status' => $sale->status?->value,
            'voided_at' => optional($sale->voided_at)->toIso8601String(),
            'void_reason' => $sale->void_reason,
            'source' => $sale->source,
            'payload' => $sale->payload,
            'lines' => $sale->items->map(fn ($item) => [
                'uuid' => $item->uuid,
                'product_uuid' => optional($item->product)->uuid,
                'product_snapshot' => $item->product_snapshot,
                'quantity' => (float) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount_amount,
                'subtotal' => (float) $item->subtotal,
                'total' => (float) $item->total,
                'note' => $item->note,
            ])->all(),
            'payments' => $sale->payments->map(fn (Payment $payment) => [
                'uuid' => $payment->uuid,
                'method' => $payment->method,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'paid_at' => optional($payment->paid_at)->toIso8601String(),
                'payload' => $payment->payload,
            ])->all(),
            'updated_at' => optional($sale->updated_at)->toIso8601String(),
            'version' => $sale->version,
            'origin_instance_id' => $sale->origin_instance_id,
        ];
    }
}
