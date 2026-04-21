<?php

namespace App\Http\Controllers\Branch;

use App\Http\Controllers\Controller;
use App\Services\Sync\BranchSyncService;
use Illuminate\Http\JsonResponse;

class SyncController extends Controller
{
    public function run(BranchSyncService $sync): JsonResponse
    {
        return response()->json([
            'message' => 'Sinkronisasi dijalankan.',
            'data' => $sync->run(),
        ]);
    }
}
