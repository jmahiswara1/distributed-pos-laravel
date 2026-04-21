<?php

use App\Enums\SaleStatus;
use App\Enums\ShiftStatus;
use App\Enums\UserRole;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Price;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\StockBalance;
use App\Models\SyncOutbox;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('pos.instance_mode', 'branch');
    config()->set('pos.branch_code', 'BR-001');
    config()->set('pos.instance_id', 'branch-instance-test');
});

it('opens a shift and records a sale into the outbox', function () {
    $branch = Branch::query()->create([
        'code' => 'BR-001',
        'name' => 'Cabang Test',
        'sync_token' => 'token',
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    Terminal::query()->create([
        'branch_id' => $branch->id,
        'code' => 'BR-001-T1',
        'name' => 'Main POS',
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    $cashier = User::factory()->create([
        'branch_id' => $branch->id,
        'role' => UserRole::Kasir,
    ]);

    $category = Category::query()->create([
        'code' => 'CAT-01',
        'name' => 'Kategori',
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    $product = Product::query()->create([
        'category_id' => $category->id,
        'sku' => 'SKU-001',
        'name' => 'Produk Test',
        'unit' => 'pcs',
        'cost_price' => 5000,
        'base_price' => 12000,
        'status' => 'active',
        'track_stock' => true,
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    Barcode::query()->create([
        'product_id' => $product->id,
        'code' => '899100010001',
        'is_primary' => true,
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    Price::query()->create([
        'product_id' => $product->id,
        'price_type' => 'selling',
        'amount' => 12000,
        'is_active' => true,
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    StockBalance::query()->create([
        'branch_id' => $branch->id,
        'product_id' => $product->id,
        'quantity' => 10,
        'origin_instance_id' => 'test',
        'version' => 1,
    ]);

    $this->actingAs($cashier)
        ->postJson(route('branch.shifts.store'), ['opening_cash' => 200000])
        ->assertOk();

    expect(Shift::query()->where('status', ShiftStatus::Open->value)->count())->toBe(1);

    $this->actingAs($cashier)
        ->postJson(route('branch.sales.store'), [
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                    'unit_price' => 12000,
                    'discount_amount' => 2000,
                ],
            ],
            'payments' => [
                [
                    'method' => 'cash',
                    'amount' => 25000,
                ],
            ],
        ])
        ->assertOk();

    $sale = Sale::query()->first();

    expect($sale)->not->toBeNull()
        ->and($sale->status)->toBe(SaleStatus::Completed)
        ->and(SyncOutbox::query()->where('entity_type', 'sales')->count())->toBe(1)
        ->and(SyncOutbox::query()->where('entity_type', 'stock_movements')->count())->toBeGreaterThan(0);
});
