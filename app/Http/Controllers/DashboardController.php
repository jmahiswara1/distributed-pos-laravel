<?php

namespace App\Http\Controllers;

use App\Services\Pos\PosService;
use App\Services\Reports\ReportService;
use App\Services\Sync\BranchSyncService;
use App\Support\PosContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        PosContext $context,
        ReportService $reports,
        BranchSyncService $sync,
        PosService $pos,
    ): Response {
        if ($context->isCentral()) {
            return Inertia::render('Central/Dashboard', [
                'overview' => $reports->centralOverview($request->string('from')->toString(), $request->string('to')->toString()),
            ]);
        }

        $branch = $context->currentBranch($request->user());
        abort_unless($branch !== null, 403);

        return Inertia::render('Branch/Dashboard', [
            'branch' => [
                'uuid' => $branch->uuid,
                'code' => $branch->code,
                'name' => $branch->name,
                'location' => $branch->location,
            ],
            'overview' => $reports->branchOverview($branch, $request->string('from')->toString(), $request->string('to')->toString()),
            'syncStatus' => $sync->status($branch),
            'activeShift' => optional($pos->activeShift($request->user(), $branch)?->load('terminal'), function ($shift) {
                return [
                    'uuid' => $shift->uuid,
                    'status' => $shift->status?->value,
                    'opened_at' => optional($shift->opened_at)->toIso8601String(),
                    'opening_cash' => (float) $shift->opening_cash,
                    'terminal' => $shift->terminal?->name,
                ];
            }),
        ]);
    }
}
