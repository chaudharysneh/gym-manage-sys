<?php

namespace App\Http\Middleware;

use App\Services\GymSettings;
use Closure;
use Illuminate\Http\Request;

class GymTimezone
{
    public function handle(Request $request, Closure $next)
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set(app(GymSettings::class)->all()['timezone']);

        try {
            return $next($request);
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
