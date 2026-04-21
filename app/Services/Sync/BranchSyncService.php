<?php

namespace App\Services\Sync;

use App\Enums\SyncStatus;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Price;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\SyncCheckpoint;
use App\Models\SyncInbox;
use App\Models\SyncOutbox;
use App\Models\Terminal;
use App\Models\User;
use App\Support\PosContext;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class BranchSyncService
{
    public function __construct(
        private readonly PosContext $context,
        private readonly SyncOutboxService $outbox,
        private readonly SyncPayloadService $payloads,
    ) {
    }

    public function run(?Branch $branch = null): array
    {
        $branch ??= $this->context->currentBranch();

        if (! $branch) {
            return [
                'pushed' => 0,
                'pulled' => 0,
                'errors' => ['Cabang aktif tidak ditemukan.'],
            ];
        }

        return [
            'push' => $this->pushPendingTransactions($branch),
            'pull' => $this->pullMasterData($branch),
            'status' => $this->status($branch),
        ];
    }

    public function status(?Branch $branch = null): array
    {
        $branch ??= $this->context->currentBranch();

        if (! $branch) {
            return [
                'pending' => 0,
                'failed' => 0,
                'sent' => 0,
                'last_synced_at' => null,
            ];
        }

        return [
            'pending' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', SyncStatus::Pending->value)->count(),
            'failed' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', SyncStatus::Failed->value)->count(),
            'sent' => SyncOutbox::query()->where('branch_id', $branch->id)->where('status', SyncStatus::Sent->value)->count(),
            'last_synced_at' => optional($branch->last_synced_at)->toIso8601String(),
        ];
    }

    public function pushPendingTransactions(Branch $branch): array
    {
        $records = SyncOutbox::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', [SyncStatus::Pending->value, SyncStatus::Failed->value])
            ->where(function ($query) {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit(100)
            ->get();

        if ($records->isEmpty()) {
            return ['sent' => 0, 'errors' => []];
        }

        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->withToken((string) $branch->sync_token)
                ->withHeaders([
                    config('pos.sync_branch_header') => $branch->code,
                ])
                ->post(rtrim((string) config('pos.central_url'), '/').'/api/sync/transactions', [
                    'instance_id' => config('pos.instance_id'),
                    'sent_at' => now()->toIso8601String(),
                    'sales' => $this->payloadGroup($records, 'sales'),
                    'shifts' => $this->payloadGroup($records, 'shifts'),
                    'cash_movements' => $this->payloadGroup($records, 'cash_movements'),
                    'stock_movements' => $this->payloadGroup($records, 'stock_movements'),
                ])
                ->throw();

            $accepted = collect($response->json('accepted', []));
            $acceptedIds = $records
                ->whereIn('entity_uuid', $accepted->pluck('record_uuid')->all())
                ->pluck('id')
                ->all();

            if ($acceptedIds !== []) {
                $this->outbox->markSent($acceptedIds);
            }

            $branch->forceFill(['last_synced_at' => now()])->save();

            return [
                'sent' => count($acceptedIds),
                'errors' => [],
            ];
        } catch (RequestException|\Throwable $exception) {
            foreach ($records as $record) {
                $this->outbox->markFailure($record, $exception);
            }

            return [
                'sent' => 0,
                'errors' => [$exception->getMessage()],
            ];
        }
    }

    public function pullMasterData(Branch $branch): array
    {
        $checkpoint = SyncCheckpoint::query()->firstOrCreate(
            [
                'branch_id' => $branch->id,
                'direction' => 'pull',
                'channel' => 'master-data',
            ],
            [
                'cursor' => null,
            ],
        );

        try {
            $response = Http::acceptJson()
                ->timeout(10)
                ->withToken((string) $branch->sync_token)
                ->withHeaders([
                    config('pos.sync_branch_header') => $branch->code,
                ])
                ->get(rtrim((string) config('pos.central_url'), '/').'/api/sync/master-data', [
                    'cursor' => $checkpoint->cursor,
                ])
                ->throw();

            $payload = $response->json();

            DB::transaction(function () use ($branch, $checkpoint, $payload) {
                $this->upsertBranches($payload['branches'] ?? []);
                $this->upsertCategories($payload['categories'] ?? [], $branch);
                $this->upsertProducts($payload['products'] ?? [], $branch);
                $this->upsertUsers($payload['users'] ?? [], $branch);
                $this->upsertTerminals($payload['terminals'] ?? [], $branch);

                $checkpoint->forceFill([
                    'cursor' => $payload['next_cursor'] ?? now()->toIso8601String(),
                    'checkpointed_at' => now(),
                    'metadata' => [
                        'counts' => [
                            'branches' => count($payload['branches'] ?? []),
                            'categories' => count($payload['categories'] ?? []),
                            'products' => count($payload['products'] ?? []),
                            'users' => count($payload['users'] ?? []),
                            'terminals' => count($payload['terminals'] ?? []),
                        ],
                    ],
                ])->save();

                $branch->forceFill(['last_synced_at' => now()])->save();
            });

            return [
                'pulled' => collect($payload)->except('next_cursor')->flatten(1)->count(),
                'errors' => [],
            ];
        } catch (RequestException|\Throwable $exception) {
            return [
                'pulled' => 0,
                'errors' => [$exception->getMessage()],
            ];
        }
    }

    public function upsertSalePayload(array $payload, Branch $branch, string $sourceInstanceId): array
    {
        return $this->consumeInboxRecord($branch, 'sales', $payload['uuid'], $sourceInstanceId, $payload, function () use ($payload, $branch) {
            $cashier = $this->resolveUserByUuid($payload['cashier_uuid'] ?? null);
            $terminal = $this->resolveTerminalByUuid($payload['terminal_uuid'] ?? null);
            $shift = $this->resolveShiftByUuid($payload['shift_uuid'] ?? null);

            $sale = Sale::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $branch->id,
                    'terminal_id' => $terminal?->id,
                    'cashier_id' => $cashier?->id,
                    'shift_id' => $shift?->id,
                    'receipt_number' => $payload['receipt_number'],
                    'subtotal' => $payload['subtotal'],
                    'discount_total' => $payload['discount_total'],
                    'tax_total' => $payload['tax_total'] ?? 0,
                    'grand_total' => $payload['grand_total'],
                    'payment_total' => $payload['payment_total'] ?? $payload['grand_total'],
                    'change_total' => $payload['change_total'] ?? 0,
                    'item_count' => $payload['item_count'] ?? count($payload['lines'] ?? []),
                    'sold_at' => Carbon::parse($payload['sold_at']),
                    'status' => $payload['status'],
                    'voided_at' => isset($payload['voided_at']) ? Carbon::parse($payload['voided_at']) : null,
                    'void_reason' => $payload['void_reason'] ?? null,
                    'source' => $payload['source'] ?? 'sync',
                    'payload' => $payload['payload'] ?? null,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );

            $sale->items()->delete();
            foreach ($payload['lines'] ?? [] as $line) {
                $sale->items()->create([
                    'uuid' => $line['uuid'],
                    'product_id' => $this->resolveProductByUuid($line['product_uuid'] ?? null)?->id,
                    'product_snapshot' => $line['product_snapshot'] ?? [],
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_amount' => $line['discount_amount'] ?? 0,
                    'subtotal' => $line['subtotal'],
                    'total' => $line['total'],
                    'note' => $line['note'] ?? null,
                ]);
            }

            $sale->payments()->delete();
            foreach ($payload['payments'] ?? [] as $payment) {
                $sale->payments()->create([
                    'uuid' => $payment['uuid'],
                    'method' => $payment['method'],
                    'amount' => $payment['amount'],
                    'reference' => $payment['reference'] ?? null,
                    'paid_at' => Carbon::parse($payment['paid_at']),
                    'payload' => $payment['payload'] ?? null,
                ]);
            }

            return 'accepted';
        });
    }

    public function upsertShiftPayload(array $payload, Branch $branch, string $sourceInstanceId): array
    {
        return $this->consumeInboxRecord($branch, 'shifts', $payload['uuid'], $sourceInstanceId, $payload, function () use ($payload, $branch) {
            Shift::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $branch->id,
                    'terminal_id' => $this->resolveTerminalByUuid($payload['terminal_uuid'] ?? null)?->id,
                    'cashier_id' => $this->resolveUserByUuid($payload['cashier_uuid'] ?? null)?->id,
                    'status' => $payload['status'],
                    'opened_at' => Carbon::parse($payload['opened_at']),
                    'opening_cash' => $payload['opening_cash'],
                    'closed_at' => isset($payload['closed_at']) ? Carbon::parse($payload['closed_at']) : null,
                    'closing_cash_expected' => $payload['closing_cash_expected'] ?? null,
                    'closing_cash_actual' => $payload['closing_cash_actual'] ?? null,
                    'variance' => $payload['variance'] ?? null,
                    'notes' => $payload['notes'] ?? null,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );

            return 'accepted';
        });
    }

    public function upsertCashMovementPayload(array $payload, Branch $branch, string $sourceInstanceId): array
    {
        return $this->consumeInboxRecord($branch, 'cash_movements', $payload['uuid'], $sourceInstanceId, $payload, function () use ($payload, $branch) {
            \App\Models\CashMovement::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $branch->id,
                    'shift_id' => $this->resolveShiftByUuid($payload['shift_uuid'] ?? null)?->id,
                    'cashier_id' => $this->resolveUserByUuid($payload['cashier_uuid'] ?? null)?->id,
                    'type' => $payload['type'],
                    'amount' => $payload['amount'],
                    'note' => $payload['note'] ?? null,
                    'happened_at' => Carbon::parse($payload['happened_at']),
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );

            return 'accepted';
        });
    }

    public function upsertStockMovementPayload(array $payload, Branch $branch, string $sourceInstanceId): array
    {
        return $this->consumeInboxRecord($branch, 'stock_movements', $payload['uuid'], $sourceInstanceId, $payload, function () use ($payload, $branch) {
            $product = $this->resolveProductByUuid($payload['product_uuid'] ?? null);

            if (! $product) {
                return 'missing-product';
            }

            StockMovement::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $branch->id,
                    'product_id' => $product->id,
                    'sale_id' => $this->resolveSaleByUuid($payload['sale_uuid'] ?? null)?->id,
                    'performed_by' => $this->resolveUserByUuid($payload['performed_by_uuid'] ?? null)?->id,
                    'type' => $payload['type'],
                    'quantity' => $payload['quantity'],
                    'note' => $payload['note'] ?? null,
                    'moved_at' => Carbon::parse($payload['moved_at']),
                    'payload' => $payload['payload'] ?? null,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );

            $balance = \App\Models\StockBalance::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'product_id' => $product->id],
                ['quantity' => 0, 'version' => 1, 'origin_instance_id' => config('pos.instance_id')],
            );

            $balance->forceFill([
                'quantity' => (float) $balance->quantity + (float) $payload['quantity'],
                'version' => $balance->version + 1,
                'synced_at' => now(),
            ])->save();

            return 'accepted';
        });
    }

    /**
     * @param  Collection<int, SyncOutbox>  $records
     * @return array<int, array<string, mixed>>
     */
    private function payloadGroup(Collection $records, string $entityType): array
    {
        return $records
            ->where('entity_type', $entityType)
            ->values()
            ->map(fn (SyncOutbox $record) => $record->payload)
            ->all();
    }

    private function upsertBranches(array $branches): void
    {
        foreach ($branches as $payload) {
            Branch::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'code' => $payload['code'],
                    'name' => $payload['name'],
                    'location' => $payload['location'] ?? null,
                    'central_api_url' => $payload['central_api_url'] ?? null,
                    'sync_token' => $payload['sync_token'] ?? null,
                    'is_active' => $payload['is_active'] ?? true,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );
        }
    }

    private function upsertCategories(array $categories, Branch $branch): void
    {
        foreach ($categories as $payload) {
            Category::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $this->resolveBranchByUuid($payload['branch_uuid'] ?? null)?->id ?? $branch->id,
                    'code' => $payload['code'],
                    'name' => $payload['name'],
                    'description' => $payload['description'] ?? null,
                    'is_active' => $payload['is_active'] ?? true,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );
        }
    }

    private function upsertProducts(array $products, Branch $branch): void
    {
        foreach ($products as $payload) {
            $product = Product::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $this->resolveBranchByUuid($payload['branch_uuid'] ?? null)?->id ?? $branch->id,
                    'category_id' => $this->resolveCategoryByUuid($payload['category_uuid'] ?? null)?->id,
                    'sku' => $payload['sku'],
                    'name' => $payload['name'],
                    'description' => $payload['description'] ?? null,
                    'unit' => $payload['unit'] ?? 'pcs',
                    'cost_price' => $payload['cost_price'] ?? 0,
                    'base_price' => $payload['base_price'] ?? 0,
                    'status' => $payload['status'] ?? 'active',
                    'track_stock' => $payload['track_stock'] ?? true,
                    'metadata' => $payload['metadata'] ?? null,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );

            Barcode::query()->where('product_id', $product->id)->delete();
            foreach ($payload['barcodes'] ?? [] as $barcode) {
                $product->barcodes()->create([
                    'uuid' => $barcode['uuid'],
                    'branch_id' => $product->branch_id,
                    'code' => $barcode['code'],
                    'is_primary' => $barcode['is_primary'] ?? false,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ]);
            }

            Price::query()->where('product_id', $product->id)->delete();
            foreach ($payload['prices'] ?? [] as $price) {
                $product->prices()->create([
                    'uuid' => $price['uuid'],
                    'branch_id' => $this->resolveBranchByUuid($price['branch_uuid'] ?? null)?->id,
                    'price_type' => $price['price_type'] ?? 'selling',
                    'amount' => $price['amount'],
                    'starts_at' => $price['starts_at'] ?? null,
                    'ends_at' => $price['ends_at'] ?? null,
                    'is_active' => $price['is_active'] ?? true,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ]);
            }
        }
    }

    private function upsertUsers(array $users, Branch $branch): void
    {
        foreach ($users as $payload) {
            User::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $this->resolveBranchByUuid($payload['branch_uuid'] ?? null)?->id ?? $branch->id,
                    'name' => $payload['name'],
                    'email' => $payload['email'],
                    'password' => $payload['password'],
                    'role' => $payload['role'] ?? 'kasir',
                    'is_active' => $payload['is_active'] ?? true,
                    'email_verified_at' => now(),
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );
        }
    }

    private function upsertTerminals(array $terminals, Branch $branch): void
    {
        foreach ($terminals as $payload) {
            Terminal::query()->updateOrCreate(
                ['uuid' => $payload['uuid']],
                [
                    'branch_id' => $this->resolveBranchByUuid($payload['branch_uuid'] ?? null)?->id ?? $branch->id,
                    'code' => $payload['code'],
                    'name' => $payload['name'],
                    'device_name' => $payload['device_name'] ?? null,
                    'is_active' => $payload['is_active'] ?? true,
                    'origin_instance_id' => $payload['origin_instance_id'] ?? config('pos.instance_id'),
                    'version' => $payload['version'] ?? 1,
                    'synced_at' => now(),
                ],
            );
        }
    }

    private function consumeInboxRecord(Branch $branch, string $entityType, string $recordUuid, string $sourceInstanceId, array $payload, callable $processor): array
    {
        $hash = hash('sha256', json_encode($payload));
        $inbox = SyncInbox::query()->firstOrNew([
            'branch_id' => $branch->id,
            'source_instance_id' => $sourceInstanceId,
            'entity_type' => $entityType,
            'record_uuid' => $recordUuid,
        ]);

        if ($inbox->exists && $inbox->payload_hash === $hash) {
            return [
                'record_uuid' => $recordUuid,
                'status' => 'duplicate',
            ];
        }

        $status = $processor();

        $inbox->fill([
            'payload_hash' => $hash,
            'payload' => $payload,
            'status' => SyncStatus::Processed,
            'processed_at' => now(),
        ])->save();

        return [
            'record_uuid' => $recordUuid,
            'status' => $status,
            'accepted_at' => now()->toIso8601String(),
        ];
    }

    private function resolveBranchByUuid(?string $uuid): ?Branch
    {
        return $uuid ? Branch::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveCategoryByUuid(?string $uuid): ?Category
    {
        return $uuid ? Category::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveProductByUuid(?string $uuid): ?Product
    {
        return $uuid ? Product::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveUserByUuid(?string $uuid): ?User
    {
        return $uuid ? User::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveTerminalByUuid(?string $uuid): ?Terminal
    {
        return $uuid ? Terminal::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveShiftByUuid(?string $uuid): ?Shift
    {
        return $uuid ? Shift::query()->where('uuid', $uuid)->first() : null;
    }

    private function resolveSaleByUuid(?string $uuid): ?Sale
    {
        return $uuid ? Sale::query()->where('uuid', $uuid)->first() : null;
    }
}
