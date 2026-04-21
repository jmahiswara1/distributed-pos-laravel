<?php

namespace App\Http\Middleware;

use App\Models\Branch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSyncToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $branchCode = $request->header(config('pos.sync_branch_header'));
        $token = $request->bearerToken() ?: $request->header(config('pos.sync_token_header'));

        abort_if(blank($branchCode) || blank($token), 401, 'Missing sync credentials.');

        $branch = Branch::query()
            ->where('code', $branchCode)
            ->where('is_active', true)
            ->first();

        abort_if($branch === null, 401, 'Unknown branch.');
        abort_unless(hash_equals((string) $branch->sync_token, (string) $token), 401, 'Invalid sync token.');

        $request->attributes->set('sync_branch', $branch);

        return $next($request);
    }
}
