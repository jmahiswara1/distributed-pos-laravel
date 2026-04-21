<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Services\Pos\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SaleController extends Controller
{
    public function store(Request $request, PosService $pos): JsonResponse
    {
        $validated = $request->validate([
            'sold_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'items.*.discount_amount' => ['nullable', 'numeric', 'min:0'],
            'items.*.note' => ['nullable', 'string'],
            'payments' => ['required', 'array', 'min:1'],
            'payments.*.method' => ['required', 'in:cash,card,transfer,qris'],
            'payments.*.amount' => ['required', 'numeric', 'min:0.01'],
            'payments.*.reference' => ['nullable', 'string', 'max:255'],
            'payments.*.note' => ['nullable', 'string'],
        ]);

        $sale = $pos->completeSale($request->user(), $validated);

        return response()->json([
            'message' => 'Transaksi berhasil disimpan.',
            'data' => [
                'uuid' => $sale->uuid,
                'receipt_url' => route('branch.receipts.show', $sale),
                'grand_total' => (float) $sale->grand_total,
            ],
        ]);
    }

    public function void(Request $request, Sale $sale, PosService $pos): JsonResponse
    {
        $validated = $request->validate([
            'void_reason' => ['required', 'string', 'min:5'],
            'manager_email' => ['nullable', 'email'],
            'manager_password' => ['nullable', 'string'],
            'manager_override_note' => ['nullable', 'string'],
            'voided_at' => ['nullable', 'date'],
        ]);

        $sale = $pos->voidSale($request->user(), $sale, $validated);

        return response()->json([
            'message' => 'Transaksi berhasil di-void.',
            'data' => [
                'uuid' => $sale->uuid,
            ],
        ]);
    }
}
