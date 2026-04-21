<?php

use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('returns master data payload for branch sync', function () {
    config()->set('pos.instance_mode', 'central');

    $branch = Branch::query()->create([
        'code' => 'BR-001',
        'name' => 'Cabang Sync',
        'sync_token' => 'sync-123',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    $category = Category::query()->create([
        'code' => 'SYNC-CAT',
        'name' => 'Sync Category',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    Product::query()->create([
        'category_id' => $category->id,
        'sku' => 'SYNC-001',
        'name' => 'Sync Product',
        'unit' => 'pcs',
        'cost_price' => 2000,
        'base_price' => 5000,
        'status' => 'active',
        'track_stock' => true,
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    Terminal::query()->create([
        'branch_id' => $branch->id,
        'code' => 'BR-001-T1',
        'name' => 'Terminal Sync',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    User::factory()->create([
        'branch_id' => $branch->id,
        'role' => UserRole::Kasir,
    ]);

    $this->withHeaders([
        config('pos.sync_branch_header') => $branch->code,
        'Authorization' => 'Bearer '.$branch->sync_token,
    ])->getJson(route('api.sync.master-data'))
        ->assertOk()
        ->assertJsonStructure([
            'next_cursor',
            'branches',
            'categories',
            'products',
            'users',
            'terminals',
        ]);
});

it('ingests transaction sync idempotently on central mode', function () {
    config()->set('pos.instance_mode', 'central');

    $branch = Branch::query()->create([
        'code' => 'BR-001',
        'name' => 'Cabang Sync',
        'sync_token' => 'sync-123',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'role' => UserRole::Kasir,
    ]);

    $terminal = Terminal::query()->create([
        'branch_id' => $branch->id,
        'code' => 'BR-001-T1',
        'name' => 'Terminal Sync',
        'origin_instance_id' => 'central',
        'version' => 1,
    ]);

    $payload = [
        'instance_id' => 'branch-instance-test',
        'shifts' => [
            [
                'uuid' => 'shift-uuid-001',
                'branch_uuid' => $branch->uuid,
                'terminal_uuid' => $terminal->uuid,
                'cashier_uuid' => $cashier->uuid,
                'status' => 'open',
                'opened_at' => now()->toIso8601String(),
                'opening_cash' => 100000,
                'version' => 1,
            ],
        ],
        'sales' => [
            [
                'uuid' => 'sale-uuid-001',
                'branch_uuid' => $branch->uuid,
                'terminal_uuid' => $terminal->uuid,
                'cashier_uuid' => $cashier->uuid,
                'shift_uuid' => 'shift-uuid-001',
                'receipt_number' => 'BR-001-TEST-001',
                'subtotal' => 50000,
                'discount_total' => 0,
                'tax_total' => 0,
                'grand_total' => 50000,
                'payment_total' => 50000,
                'change_total' => 0,
                'item_count' => 0,
                'sold_at' => now()->toIso8601String(),
                'status' => 'completed',
                'lines' => [],
                'payments' => [],
                'version' => 1,
            ],
        ],
        'cash_movements' => [],
        'stock_movements' => [],
    ];

    $headers = [
        config('pos.sync_branch_header') => $branch->code,
        'Authorization' => 'Bearer '.$branch->sync_token,
    ];

    $this->withHeaders($headers)
        ->postJson(route('api.sync.transactions'), $payload)
        ->assertOk();

    $this->withHeaders($headers)
        ->postJson(route('api.sync.transactions'), $payload)
        ->assertOk();

    expect(\App\Models\Sale::query()->where('uuid', 'sale-uuid-001')->count())->toBe(1)
        ->and(\App\Models\Shift::query()->where('uuid', 'shift-uuid-001')->count())->toBe(1);
});
