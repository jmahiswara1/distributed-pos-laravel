<?php

namespace App\Http\Controllers\Central;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Barcode;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Price;
use App\Models\Product;
use App\Models\Terminal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MasterDataController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Central/MasterData', [
            'branches' => Branch::query()->with('terminals')->orderBy('name')->get()->map(fn (Branch $branch) => [
                'id' => $branch->id,
                'uuid' => $branch->uuid,
                'code' => $branch->code,
                'name' => $branch->name,
                'location' => $branch->location,
                'central_api_url' => $branch->central_api_url,
                'sync_token' => $branch->sync_token,
                'is_active' => $branch->is_active,
                'last_synced_at' => optional($branch->last_synced_at)->toIso8601String(),
                'terminals' => $branch->terminals->map(fn (Terminal $terminal) => [
                    'uuid' => $terminal->uuid,
                    'code' => $terminal->code,
                    'name' => $terminal->name,
                    'is_active' => $terminal->is_active,
                ])->all(),
            ])->all(),
            'categories' => Category::query()->orderBy('name')->get()->map(fn (Category $category) => [
                'id' => $category->id,
                'uuid' => $category->uuid,
                'branch_id' => $category->branch_id,
                'code' => $category->code,
                'name' => $category->name,
                'description' => $category->description,
                'is_active' => $category->is_active,
            ])->all(),
            'products' => Product::query()
                ->with(['category', 'branch', 'barcodes', 'prices'])
                ->latest()
                ->take(100)
                ->get()
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'uuid' => $product->uuid,
                    'branch_id' => $product->branch_id,
                    'branch_name' => $product->branch?->name,
                    'category_id' => $product->category_id,
                    'category_name' => $product->category?->name,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'description' => $product->description,
                    'unit' => $product->unit,
                    'cost_price' => (float) $product->cost_price,
                    'base_price' => (float) $product->base_price,
                    'status' => $product->status,
                    'track_stock' => $product->track_stock,
                    'barcodes' => $product->barcodes->pluck('code')->all(),
                ])->all(),
            'users' => User::query()->with('branch')->orderBy('name')->get()->map(fn (User $user) => [
                'id' => $user->id,
                'uuid' => $user->uuid,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role?->value,
                'branch_id' => $user->branch_id,
                'branch_name' => $user->branch?->name,
                'is_active' => $user->is_active,
            ])->all(),
            'roleOptions' => collect(UserRole::cases())->map(fn (UserRole $role) => [
                'value' => $role->value,
                'label' => $role->label(),
            ])->all(),
        ]);
    }

    public function storeBranch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:branches,code'],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:255'],
            'central_api_url' => ['nullable', 'url'],
            'is_active' => ['boolean'],
        ]);

        $branch = Branch::query()->create([
            ...$validated,
            'sync_token' => Str::random(40),
            'is_active' => $validated['is_active'] ?? true,
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);

        $branch->terminals()->create([
            'code' => $branch->code.'-T1',
            'name' => 'Main POS',
            'device_name' => 'Browser Terminal',
            'is_active' => true,
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);

        return back()->with('success', 'Cabang berhasil ditambahkan.');
    }

    public function updateBranch(Request $request, Branch $branch): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:branches,code,'.$branch->id],
            'name' => ['required', 'string', 'max:120'],
            'location' => ['nullable', 'string', 'max:255'],
            'central_api_url' => ['nullable', 'url'],
            'sync_token' => ['nullable', 'string', 'min:20'],
            'is_active' => ['boolean'],
        ]);

        $branch->forceFill([
            ...$validated,
            'version' => $branch->version + 1,
            'synced_at' => null,
        ])->save();

        return back()->with('success', 'Cabang berhasil diperbarui.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:60', 'unique:categories,code'],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        Category::query()->create([
            ...$validated,
            'is_active' => $validated['is_active'] ?? true,
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);

        return back()->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function updateCategory(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'code' => ['required', 'string', 'max:60', 'unique:categories,code,'.$category->id],
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ]);

        $category->forceFill([
            ...$validated,
            'version' => $category->version + 1,
            'synced_at' => null,
        ])->save();

        return back()->with('success', 'Kategori berhasil diperbarui.');
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'sku' => ['required', 'string', 'max:80', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:20'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'barcode_values' => ['nullable', 'string'],
            'status' => ['required', 'string', 'max:30'],
            'track_stock' => ['boolean'],
        ]);

        $product = Product::query()->create([
            'branch_id' => $validated['branch_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'unit' => $validated['unit'],
            'cost_price' => $validated['cost_price'],
            'base_price' => $validated['base_price'],
            'status' => $validated['status'],
            'track_stock' => $validated['track_stock'] ?? true,
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);

        $this->syncProductPricingAndBarcode($product, $validated);

        return back()->with('success', 'Produk berhasil ditambahkan.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'category_id' => ['nullable', 'exists:categories,id'],
            'sku' => ['required', 'string', 'max:80', 'unique:products,sku,'.$product->id],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string'],
            'unit' => ['required', 'string', 'max:20'],
            'cost_price' => ['required', 'numeric', 'min:0'],
            'base_price' => ['required', 'numeric', 'min:0'],
            'barcode_values' => ['nullable', 'string'],
            'status' => ['required', 'string', 'max:30'],
            'track_stock' => ['boolean'],
        ]);

        $product->forceFill([
            'branch_id' => $validated['branch_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'sku' => $validated['sku'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'unit' => $validated['unit'],
            'cost_price' => $validated['cost_price'],
            'base_price' => $validated['base_price'],
            'status' => $validated['status'],
            'track_stock' => $validated['track_stock'] ?? true,
            'version' => $product->version + 1,
            'synced_at' => null,
        ])->save();

        $product->barcodes()->delete();
        $product->prices()->delete();
        $this->syncProductPricingAndBarcode($product, $validated);

        return back()->with('success', 'Produk berhasil diperbarui.');
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', 'in:superadmin_pusat,manager_cabang,kasir'],
            'is_active' => ['boolean'],
        ]);

        User::query()->create([
            ...$validated,
            'is_active' => $validated['is_active'] ?? true,
            'email_verified_at' => now(),
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);

        return back()->with('success', 'User berhasil ditambahkan.');
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['nullable', 'exists:branches,id'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['required', 'in:superadmin_pusat,manager_cabang,kasir'],
            'is_active' => ['boolean'],
        ]);

        if (blank($validated['password'] ?? null)) {
            unset($validated['password']);
        }

        $user->forceFill([
            ...$validated,
            'is_active' => $validated['is_active'] ?? true,
            'version' => $user->version + 1,
            'synced_at' => null,
        ])->save();

        return back()->with('success', 'User berhasil diperbarui.');
    }

    private function syncProductPricingAndBarcode(Product $product, array $validated): void
    {
        $barcodes = collect(explode(',', (string) ($validated['barcode_values'] ?? '')))
            ->map(fn (string $barcode) => trim($barcode))
            ->filter()
            ->unique()
            ->values();

        $barcodes->each(function (string $code, int $index) use ($product): void {
            Barcode::query()->create([
                'product_id' => $product->id,
                'branch_id' => $product->branch_id,
                'code' => $code,
                'is_primary' => $index === 0,
                'origin_instance_id' => config('pos.instance_id'),
                'version' => 1,
            ]);
        });

        Price::query()->create([
            'product_id' => $product->id,
            'branch_id' => $product->branch_id,
            'price_type' => 'selling',
            'amount' => $validated['base_price'],
            'is_active' => true,
            'origin_instance_id' => config('pos.instance_id'),
            'version' => 1,
        ]);
    }
}
