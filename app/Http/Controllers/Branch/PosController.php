<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Product;
use App\Services\Pos\PosService;
use App\Support\PosContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function index(Request $request, PosContext $context, PosService $pos): Response
    {
        $branch = $context->currentBranch($request->user());
        abort_unless($branch !== null, 403);

        return Inertia::render('Branch/Pos', [
            'branch' => [
                'uuid' => $branch->uuid,
                'code' => $branch->code,
                'name' => $branch->name,
            ],
            'terminal' => optional($context->currentTerminal($request->user()), fn ($terminal) => [
                'uuid' => $terminal->uuid,
                'code' => $terminal->code,
                'name' => $terminal->name,
            ]),
            'activeShift' => optional($pos->activeShift($request->user(), $branch)?->load('terminal'), fn ($shift) => [
                'uuid' => $shift->uuid,
                'status' => $shift->status?->value,
                'opened_at' => optional($shift->opened_at)->toIso8601String(),
                'opening_cash' => (float) $shift->opening_cash,
                'terminal' => $shift->terminal?->name,
            ]),
            'featuredProducts' => $this->mapProducts(
                Product::query()
                    ->with(['barcodes', 'prices', 'stockBalances' => fn ($query) => $query->where('branch_id', $branch->id)])
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->limit(12)
                    ->get(),
                $branch,
            ),
        ]);
    }

    public function catalog(Request $request, PosContext $context): JsonResponse
    {
        $branch = $context->currentBranch($request->user());
        abort_unless($branch instanceof Branch, 403);

        $search = trim((string) $request->query('q', ''));

        $products = Product::query()
            ->with(['barcodes', 'prices', 'stockBalances' => fn ($query) => $query->where('branch_id', $branch->id)])
            ->where('status', 'active')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%')
                        ->orWhereHas('barcodes', fn ($barcodeQuery) => $barcodeQuery->where('code', 'like', '%'.$search.'%'));
                });
            })
            ->limit(25)
            ->get();

        return response()->json([
            'data' => $this->mapProducts($products, $branch),
        ]);
    }

    private function mapProducts($products, Branch $branch): array
    {
        return $products->map(function (Product $product) use ($branch) {
            $branchPrice = $product->prices->first(fn ($price) => $price->branch_id === $branch->id && $price->is_active);
            $globalPrice = $product->prices->first(fn ($price) => $price->branch_id === null && $price->is_active);
            $stock = $product->stockBalances->first()?->quantity;

            return [
                'id' => $product->id,
                'uuid' => $product->uuid,
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'barcode' => optional($product->barcodes->firstWhere('is_primary', true) ?: $product->barcodes->first())->code,
                'price' => (float) ($branchPrice?->amount ?? $globalPrice?->amount ?? $product->base_price),
                'stock' => $stock !== null ? (float) $stock : null,
            ];
        })->all();
    }
}
