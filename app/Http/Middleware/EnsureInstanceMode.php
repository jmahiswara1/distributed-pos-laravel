<?php

namespace App\Http\Middleware;

use App\Enums\InstanceMode;
use App\Support\PosContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstanceMode
{
    public function __construct(private readonly PosContext $context)
    {
    }

    public function handle(Request $request, Closure $next, string $expectedMode): Response
    {
        abort_unless($this->context->mode() === InstanceMode::from($expectedMode), 404);

        return $next($request);
    }
}
