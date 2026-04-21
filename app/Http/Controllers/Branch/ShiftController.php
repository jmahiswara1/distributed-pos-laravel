<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Services\Pos\PosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShiftController extends Controller
{
    public function store(Request $request, PosService $pos): JsonResponse
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'opened_at' => ['nullable', 'date'],
        ]);

        $shift = $pos->openShift($request->user(), $validated);

        return response()->json([
            'message' => 'Shift berhasil dibuka.',
            'data' => [
                'uuid' => $shift->uuid,
            ],
        ]);
    }

    public function close(Request $request, PosService $pos): JsonResponse
    {
        $validated = $request->validate([
            'closing_cash_actual' => ['required', 'numeric', 'min:0'],
            'drop_note' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'closed_at' => ['nullable', 'date'],
        ]);

        $shift = $pos->closeShift($request->user(), $validated);

        return response()->json([
            'message' => 'Shift berhasil ditutup.',
            'data' => [
                'uuid' => $shift->uuid,
                'variance' => (float) $shift->variance,
            ],
        ]);
    }
}
