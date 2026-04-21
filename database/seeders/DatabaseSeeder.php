<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Price;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $branchOne = Branch::query()->firstOrCreate(
            ['code' => 'BR-001'],
            [
                'name' => 'Cabang Sudirman',
                'location' => 'Jakarta Pusat',
                'sync_token' => 'sync-token-branch-001',
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        $branchTwo = Branch::query()->firstOrCreate(
            ['code' => 'BR-002'],
            [
                'name' => 'Cabang Bandung',
                'location' => 'Bandung',
                'sync_token' => 'sync-token-branch-002',
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        foreach ([$branchOne, $branchTwo] as $index => $branch) {
            Terminal::query()->firstOrCreate(
                ['branch_id' => $branch->id, 'code' => $branch->code.'-T1'],
                [
                    'name' => 'Main POS '.($index + 1),
                    'device_name' => 'Browser Terminal',
                    'origin_instance_id' => 'seed',
                    'version' => 1,
                ],
            );
        }

        $beverages = Category::query()->firstOrCreate(
            ['code' => 'BEV'],
            [
                'name' => 'Beverages',
                'description' => 'Minuman dingin dan panas',
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        $snacks = Category::query()->firstOrCreate(
            ['code' => 'SNACK'],
            [
                'name' => 'Snacks',
                'description' => 'Cemilan dan makanan ringan',
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        $products = [
            ['sku' => 'AMR-001', 'name' => 'Americano', 'category' => $beverages, 'barcode' => '899100000001', 'price' => 18000],
            ['sku' => 'LAT-002', 'name' => 'Cafe Latte', 'category' => $beverages, 'barcode' => '899100000002', 'price' => 24000],
            ['sku' => 'CRS-003', 'name' => 'Butter Croissant', 'category' => $snacks, 'barcode' => '899100000003', 'price' => 22000],
        ];

        foreach ($products as $data) {
            $product = Product::query()->firstOrCreate(
                ['sku' => $data['sku']],
                [
                    'category_id' => $data['category']->id,
                    'name' => $data['name'],
                    'unit' => 'pcs',
                    'cost_price' => $data['price'] * 0.45,
                    'base_price' => $data['price'],
                    'status' => 'active',
                    'track_stock' => true,
                    'origin_instance_id' => 'seed',
                    'version' => 1,
                ],
            );

            Barcode::query()->firstOrCreate(
                ['code' => $data['barcode']],
                [
                    'product_id' => $product->id,
                    'code' => $data['barcode'],
                    'is_primary' => true,
                    'origin_instance_id' => 'seed',
                    'version' => 1,
                ],
            );

            Price::query()->firstOrCreate(
                ['product_id' => $product->id, 'price_type' => 'selling', 'branch_id' => null],
                [
                    'amount' => $data['price'],
                    'is_active' => true,
                    'origin_instance_id' => 'seed',
                    'version' => 1,
                ],
            );

            foreach ([$branchOne, $branchTwo] as $branch) {
                StockBalance::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'product_id' => $product->id],
                    [
                        'quantity' => 25,
                        'origin_instance_id' => 'seed',
                        'version' => 1,
                    ],
                );
            }
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@pos.test'],
            [
                'name' => 'Superadmin POS',
                'password' => Hash::make('password'),
                'role' => UserRole::SuperadminPusat,
                'is_active' => true,
                'email_verified_at' => now(),
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'manager@branch.test'],
            [
                'branch_id' => $branchOne->id,
                'name' => 'Manager Cabang',
                'password' => Hash::make('password'),
                'role' => UserRole::ManagerCabang,
                'is_active' => true,
                'email_verified_at' => now(),
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'cashier@branch.test'],
            [
                'branch_id' => $branchOne->id,
                'name' => 'Kasir Utama',
                'password' => Hash::make('password'),
                'role' => UserRole::Kasir,
                'is_active' => true,
                'email_verified_at' => now(),
                'origin_instance_id' => 'seed',
                'version' => 1,
            ],
        );
    }
}
