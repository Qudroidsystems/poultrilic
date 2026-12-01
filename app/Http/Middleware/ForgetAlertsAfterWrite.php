<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** After any form is saved, rebuild the alerts list on the next look (it is cached for a few minutes otherwise). */
class ForgetAlertsAfterWrite
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $request->isMethodSafe()) {
            Cache::forget('alert_center');
        }

        return $response;
    }
}
