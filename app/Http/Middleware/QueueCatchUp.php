<?php

namespace App\Http\Middleware;

use App\Jobs\CatchUpGenerations;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class QueueCatchUp
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null) {
            CatchUpGenerations::dispatchThrottled();
        }

        return $next($request);
    }
}
