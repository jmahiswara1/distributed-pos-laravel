<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\Terminal;
use App\Models\User;
use App\Services\Sync\BranchSyncService;
use App\Services\Sync\SyncPayloadService;
use App\Support\PosContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SyncController extends Controller
{
    public function __construct(private readonly PosContext $context)
    {
    }

    public function transactions(Request $request, BranchSyncService $sync): JsonResponse
    {
        abort_unless($this->context->isCentral(), 404);

        /** @var Branch $branch */
        $branch = $request->attributes->get('sync_branch');
        $sourceInstanceId = (string) $request->input('instance_id', $branch->code);
        $accepted = [];

        foreach ($request->input('shifts', []) as $payload) {
            $accepted[] = $sync->upsertShiftPayload($payload, $branch, $sourceInstanceId);
        }

        foreach ($request->input('sales', []) as $payload) {
            $accepted[] = $sync->upsertSalePayload($payload, $branch, $sourceInstanceId);
        }

        foreach ($request->input('cash_movements', []) as $payload) {
            $accepted[] = $sync->upsertCashMovementPayload($payload, $branch, $sourceInstanceId);
        }

        foreach ($request->input('stock_movements', []) as $payload) {
            $accepted[] = $sync->upsertStockMovementPayload($payload, $branch, $sourceInstanceId);
        }

        $branch->forceFill(['last_synced_at' => now()])->save();

        return response()->json([
            'accepted' => $accepted,
        ]);
    }

    public function masterData(Request $request, SyncPayloadService $payloads): JsonResponse
    {
        abort_unless($this->context->isCentral(), 404);

        /** @var Branch $syncBranch */
        $syncBranch = $request->attributes->get('sync_branch');
        $cursor = $request->query('cursor');
        $from = $cursor ? Carbon::parse($cursor) : Carbon::create(2000, 1, 1);
        $nextCursor = now()->toIso8601String();

        $categories = Category::query()
            ->with('branch')
            ->where(function ($query) use ($syncBranch) {
                $query->whereNull('branch_id')->orWhere('branch_id', $syncBranch->id);
            })
            ->where('updated_at', '>=', $from)
            ->get()
            ->map(fn (Category $category) => $payloads->category($category))
            ->all();

        $products = Product::query()
            ->with(['branch', 'category', 'barcodes', 'prices.branch'])
            ->where(function ($query) use ($syncBranch) {
                $query->whereNull('branch_id')->orWhere('branch_id', $syncBranch->id);
            })
            ->where('updated_at', '>=', $from)
            ->get()
            ->map(fn (Product $product) => $payloads->product($product))
            ->all();

        $users = User::query()
            ->with('branch')
            ->where(function ($query) use ($syncBranch) {
                $query->whereNull('branch_id')
                    ->orWhere('branch_id', $syncBranch->id);
            })
            ->where('updated_at', '>=', $from)
            ->get()
            ->map(fn (User $user) => $payloads->user($user))
            ->all();

        $terminals = Terminal::query()
            ->with('branch')
            ->where('branch_id', $syncBranch->id)
            ->where('updated_at', '>=', $from)
            ->get()
            ->map(fn (Terminal $terminal) => $payloads->terminal($terminal))
            ->all();

        return response()->json([
            'next_cursor' => $nextCursor,
            'branches' => [$payloads->branch($syncBranch->loadMissing('terminals'))],
            'categories' => $categories,
            'products' => $products,
            'users' => $users,
            'terminals' => $terminals,
        ]);
    }

    public function status(Request $request, BranchSyncService $sync): JsonResponse
    {
        abort_unless($this->context->isCentral(), 404);

        /** @var Branch $branch */
        $branch = $request->attributes->get('sync_branch');

        return response()->json([
            'branch' => [
                'uuid' => $branch->uuid,
                'code' => $branch->code,
                'name' => $branch->name,
                'last_synced_at' => optional($branch->last_synced_at)->toIso8601String(),
            ],
            'sync' => $sync->status($branch),
        ]);
    }
}
