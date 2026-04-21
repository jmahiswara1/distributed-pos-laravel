<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Services\Pos\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashMovementController extends Controller
{
    public function store(Request $request, PosService $pos): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:cash_in,cash_out'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'note' => ['nullable', 'string', 'max:255'],
            'happened_at' => ['nullable', 'date'],
        ]);

        $movement = $pos->recordCashMovement($request->user(), $validated);

        return response()->json([
            'message' => 'Pergerakan kas berhasil dicatat.',
            'data' => [
                'uuid' => $movement->uuid,
            ],
        ]);
    }
}
