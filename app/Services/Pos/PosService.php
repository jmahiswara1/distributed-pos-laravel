<?php

namespace App\Services\Pos;

use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Sync\SyncOutboxService;
use App\Services\Sync\SyncPayloadService;
use App\Support\PosContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosService
{
    public function __construct(
        private readonly PosContext $context,
        private readonly SyncOutboxService $outbox,
        private readonly SyncPayloadService $payloads,
    ) {
    }

    public function openShift(User $user, array $attributes): Shift
    {
        $branch = $this->resolveBranch($user);

        if ($this->activeShift($user, $branch)) {
            throw ValidationException::withMessages([
                'opening_cash' => 'Kasir masih memiliki shift yang terbuka.',
            ]);
        }

        return DB::transaction(function () use ($attributes, $branch, $user) {
            $shift = Shift::query()->create([
                'branch_id' => $branch->id,
                'terminal_id' => $this->context->currentTerminal($user)?->id,
                'cashier_id' => $user->id,
                'status' => ShiftStatus::Open,
                'opened_at' => Carbon::parse($attributes['opened_at'] ?? now()),
                'opening_cash' => $attributes['opening_cash'],
                'notes' => $attributes['notes'] ?? null,
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);

            $movement = CashMovement::query()->create([
                'branch_id' => $branch->id,
                'shift_id' => $shift->id,
                'cashier_id' => $user->id,
                'type' => 'opening_float',
                'amount' => $attributes['opening_cash'],
                'note' => 'Saldo awal shift',
                'happened_at' => $shift->opened_at,
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);

            $this->outbox->queue($branch, 'shifts', $shift->uuid, $this->payloads->shift($shift));
            $this->outbox->queue($branch, 'cash_movements', $movement->uuid, $this->payloads->cashMovement($movement));

            return $shift->load(['terminal', 'cashier']);
        });
    }

    public function closeShift(User $user, array $attributes): Shift
    {
        $branch = $this->resolveBranch($user);
        $shift = $this->requireOpenShift($user, $branch);

        return DB::transaction(function () use ($attributes, $branch, $shift) {
            $cashSales = $shift->sales()
                ->where('status', SaleStatus::Completed->value)
                ->with('payments')
                ->get()
                ->sum(fn (Sale $sale) => $sale->payments->where('method', 'cash')->sum('amount') - $sale->change_total);

            $cashDelta = $shift->cashMovements()
                ->whereIn('type', ['opening_float', 'cash_in', 'cash_out', 'closing_drop'])
                ->get()
                ->sum(function (CashMovement $movement) {
                    return match ($movement->type) {
                        'cash_out', 'closing_drop' => -1 * (float) $movement->amount,
                        default => (float) $movement->amount,
                    };
                });

            $expected = $cashSales + $cashDelta;
            $actual = (float) $attributes['closing_cash_actual'];

            $shift->forceFill([
                'status' => ShiftStatus::Closed,
                'closed_at' => Carbon::parse($attributes['closed_at'] ?? now()),
                'closing_cash_expected' => $expected,
                'closing_cash_actual' => $actual,
                'variance' => $actual - $expected,
                'notes' => $attributes['notes'] ?? $shift->notes,
                'version' => $shift->version + 1,
            ])->save();

            $movement = CashMovement::query()->create([
                'branch_id' => $branch->id,
                'shift_id' => $shift->id,
                'cashier_id' => $shift->cashier_id,
                'type' => 'closing_drop',
                'amount' => $actual,
                'note' => $attributes['drop_note'] ?? 'Setoran tutup kas',
                'happened_at' => $shift->closed_at,
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);

            $this->outbox->queue($branch, 'shifts', $shift->uuid, $this->payloads->shift($shift));
            $this->outbox->queue($branch, 'cash_movements', $movement->uuid, $this->payloads->cashMovement($movement));

            return $shift->load(['cashier', 'terminal']);
        });
    }

    public function recordCashMovement(User $user, array $attributes): CashMovement
    {
        $branch = $this->resolveBranch($user);
        $shift = $this->requireOpenShift($user, $branch);

        return DB::transaction(function () use ($attributes, $branch, $shift, $user) {
            $movement = CashMovement::query()->create([
                'branch_id' => $branch->id,
                'shift_id' => $shift->id,
                'cashier_id' => $user->id,
                'type' => $attributes['type'],
                'amount' => $attributes['amount'],
                'note' => $attributes['note'] ?? null,
                'happened_at' => Carbon::parse($attributes['happened_at'] ?? now()),
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);

            $this->outbox->queue($branch, 'cash_movements', $movement->uuid, $this->payloads->cashMovement($movement));

            return $movement;
        });
    }

    public function completeSale(User $user, array $attributes): Sale
    {
        $branch = $this->resolveBranch($user);
        $shift = $this->requireOpenShift($user, $branch);
        $terminal = $this->context->currentTerminal($user);

        $productIds = collect($attributes['items'])->pluck('product_id')->all();
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->with(['barcodes', 'prices' => fn ($query) => $query->orderByDesc('branch_id')])
            ->get()
            ->keyBy('id');

        if (count($productIds) !== $products->count()) {
            throw ValidationException::withMessages([
                'items' => 'Ada produk yang tidak valid di keranjang.',
            ]);
        }

        return DB::transaction(function () use ($attributes, $branch, $products, $shift, $terminal, $user) {
            $sale = new Sale([
                'branch_id' => $branch->id,
                'terminal_id' => $terminal?->id,
                'cashier_id' => $user->id,
                'shift_id' => $shift->id,
                'receipt_number' => $this->generateReceiptNumber($branch),
                'sold_at' => Carbon::parse($attributes['sold_at'] ?? now()),
                'status' => SaleStatus::Completed,
                'source' => 'pos',
                'payload' => [
                    'notes' => $attributes['notes'] ?? null,
                ],
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);
            $sale->save();

            $subtotal = 0.0;
            $discountTotal = 0.0;
            $stockMovements = [];

            foreach ($attributes['items'] as $index => $item) {
                $product = $products[(int) $item['product_id']];
                $quantity = (float) $item['quantity'];
                $unitPrice = (float) ($item['unit_price'] ?? $this->resolveProductPrice($product, $branch));
                $lineDiscount = (float) ($item['discount_amount'] ?? 0);
                $lineSubtotal = $quantity * $unitPrice;
                $lineTotal = $lineSubtotal - $lineDiscount;

                $subtotal += $lineSubtotal;
                $discountTotal += $lineDiscount;

                $saleItem = SaleItem::query()->create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_snapshot' => [
                        'uuid' => $product->uuid,
                        'sku' => $product->sku,
                        'name' => $product->name,
                        'unit' => $product->unit,
                        'barcode' => optional($product->barcodes->firstWhere('is_primary', true) ?: $product->barcodes->first())->code,
                    ],
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'discount_amount' => $lineDiscount,
                    'subtotal' => $lineSubtotal,
                    'total' => $lineTotal,
                    'note' => $item['note'] ?? null,
                ]);

                if ($product->track_stock) {
                    $balance = StockBalance::query()->firstOrCreate(
                        ['branch_id' => $branch->id, 'product_id' => $product->id],
                        [
                            'quantity' => 0,
                            'origin_instance_id' => config('pos.instance_id'),
                            'version' => 1,
                        ],
                    );

                    $balance->forceFill([
                        'quantity' => (float) $balance->quantity - $quantity,
                        'version' => $balance->version + 1,
                    ])->save();

                    $stockMovements[] = StockMovement::query()->create([
                        'branch_id' => $branch->id,
                        'product_id' => $product->id,
                        'sale_id' => $sale->id,
                        'performed_by' => $user->id,
                        'type' => 'sale',
                        'quantity' => -1 * $quantity,
                        'note' => 'Penjualan item #'.($index + 1),
                        'moved_at' => $sale->sold_at,
                        'payload' => [
                            'sale_item_uuid' => $saleItem->uuid,
                        ],
                        'origin_instance_id' => config('pos.instance_id'),
                        'version' => 1,
                    ]);
                }
            }

            $grandTotal = $subtotal - $discountTotal;
            $payments = collect($attributes['payments']);
            $paymentTotal = (float) $payments->sum('amount');

            if ($paymentTotal < $grandTotal) {
                throw ValidationException::withMessages([
                    'payments' => 'Total pembayaran kurang dari grand total transaksi.',
                ]);
            }

            foreach ($payments as $payment) {
                $sale->payments()->create([
                    'method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'reference' => $payment['reference'] ?? null,
                    'paid_at' => Carbon::parse($payment['paid_at'] ?? $sale->sold_at),
                    'payload' => [
                        'note' => $payment['note'] ?? null,
                    ],
                ]);
            }

            $sale->forceFill([
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'tax_total' => 0,
                'grand_total' => $grandTotal,
                'payment_total' => $paymentTotal,
                'change_total' => max($paymentTotal - $grandTotal, 0),
                'item_count' => count($attributes['items']),
            ])->save();

            $sale->load(['branch', 'terminal', 'cashier', 'shift', 'items.product', 'payments']);
            $this->outbox->queue($branch, 'sales', $sale->uuid, $this->payloads->sale($sale));

            foreach ($stockMovements as $movement) {
                $this->outbox->queue($branch, 'stock_movements', $movement->uuid, $this->payloads->stockMovement($movement));
            }

            return $sale;
        });
    }

    public function voidSale(User $actor, Sale $sale, array $attributes): Sale
    {
        $branch = $this->resolveBranch($actor);
        $sale->loadMissing(['branch', 'items.product']);

        if ($sale->branch_id !== $branch->id) {
            throw ValidationException::withMessages([
                'sale' => 'Transaksi tidak ditemukan di cabang aktif.',
            ]);
        }

        if ($sale->status === SaleStatus::Voided) {
            throw ValidationException::withMessages([
                'sale' => 'Transaksi sudah dibatalkan sebelumnya.',
            ]);
        }

        $manager = null;
        if ($actor->role === UserRole::Kasir || (float) $sale->grand_total > config('pos.void_limit')) {
            $manager = $this->authorizeManagerOverride($actor, $attributes, $branch);
        }

        return DB::transaction(function () use ($actor, $attributes, $branch, $manager, $sale) {
            $sale->forceFill([
                'status' => SaleStatus::Voided,
                'voided_at' => Carbon::parse($attributes['voided_at'] ?? now()),
                'voided_by' => $actor->id,
                'void_reason' => $attributes['void_reason'],
                'manager_override_by' => $manager?->id,
                'manager_override_note' => $attributes['manager_override_note'] ?? null,
                'version' => $sale->version + 1,
            ])->save();

            $sale->loadMissing('items.product');
            foreach ($sale->items as $item) {
                if (! $item->product?->track_stock) {
                    continue;
                }

                $balance = StockBalance::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'product_id' => $item->product_id],
                    [
                        'quantity' => 0,
                        'origin_instance_id' => config('pos.instance_id'),
                        'version' => 1,
                    ],
                );

                $balance->forceFill([
                    'quantity' => (float) $balance->quantity + (float) $item->quantity,
                    'version' => $balance->version + 1,
                ])->save();

                $movement = StockMovement::query()->create([
                    'branch_id' => $branch->id,
                    'product_id' => $item->product_id,
                    'sale_id' => $sale->id,
                    'performed_by' => $actor->id,
                    'type' => 'void',
                    'quantity' => (float) $item->quantity,
                    'note' => 'Void transaksi '.$sale->receipt_number,
                    'moved_at' => $sale->voided_at,
                    'payload' => [
                        'sale_item_uuid' => $item->uuid,
                    ],
                    'origin_instance_id' => config('pos.instance_id'),
                    'version' => 1,
                ]);

                $this->outbox->queue($branch, 'stock_movements', $movement->uuid, $this->payloads->stockMovement($movement));
            }

            $sale->load(['branch', 'terminal', 'cashier', 'shift', 'items.product', 'payments']);
            $this->outbox->queue($branch, 'sales', $sale->uuid, $this->payloads->sale($sale));

            return $sale;
        });
    }

    public function activeShift(User $user, Branch $branch): ?Shift
    {
        return Shift::query()
            ->where('branch_id', $branch->id)
            ->where('cashier_id', $user->id)
            ->where('status', ShiftStatus::Open->value)
            ->latest('opened_at')
            ->first();
    }

    private function requireOpenShift(User $user, Branch $branch): Shift
    {
        $shift = $this->activeShift($user, $branch);

        if (! $shift) {
            throw ValidationException::withMessages([
                'shift' => 'Kasir belum membuka shift.',
            ]);
        }

        return $shift;
    }

    private function resolveBranch(User $user): Branch
    {
        $branch = $this->context->currentBranch($user);

        if (! $branch) {
            throw ValidationException::withMessages([
                'branch' => 'Cabang aktif tidak ditemukan untuk user ini.',
            ]);
        }

        return $branch;
    }

    private function resolveProductPrice(Product $product, Branch $branch): float
    {
        $branchPrice = $product->prices->first(fn ($price) => $price->branch_id === $branch->id && $price->is_active);
        $globalPrice = $product->prices->first(fn ($price) => $price->branch_id === null && $price->is_active);

        return (float) ($branchPrice?->amount ?? $globalPrice?->amount ?? $product->base_price);
    }

    private function authorizeManagerOverride(User $actor, array $attributes, Branch $branch): User
    {
        $email = $attributes['manager_email'] ?? null;
        $password = $attributes['manager_password'] ?? null;

        if (! $email || ! $password) {
            throw ValidationException::withMessages([
                'manager_email' => 'Override manager wajib diisi untuk void ini.',
            ]);
        }

        $manager = User::query()
            ->where('email', $email)
            ->whereIn('role', [UserRole::ManagerCabang->value, UserRole::SuperadminPusat->value])
            ->where('is_active', true)
            ->where(function ($query) use ($branch) {
                $query->whereNull('branch_id')->orWhere('branch_id', $branch->id);
            })
            ->first();

        if (! $manager || ! Hash::check($password, $manager->password) || $manager->id === $actor->id) {
            throw ValidationException::withMessages([
                'manager_email' => 'Kredensial manager tidak valid.',
            ]);
        }

        return $manager;
    }

    private function generateReceiptNumber(Branch $branch): string
    {
        return sprintf('%s-%s-%s', $branch->code, now()->format('YmdHis'), Str::upper(Str::random(4)));
    }
}
