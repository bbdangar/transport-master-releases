<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Minimal gate for the trading dashboard. The kill switch lives behind it, so
 * outside local/testing a shared token is mandatory: pass ?token=... once and
 * it is kept in the session. Swap this for real auth (Breeze/Fortify) before
 * exposing the dashboard to more than one operator.
 */
class DashboardAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('trading.dashboard.token');

        if (blank($token)) {
            abort_unless(
                app()->environment(['local', 'testing']),
                403,
                'Set TRADING_DASHBOARD_TOKEN to access the dashboard outside local development.',
            );

            return $next($request);
        }

        if (hash_equals($token, (string) $request->query('token', ''))) {
            $request->session()->put('dashboard_token', $token);

            return $next($request);
        }

        abort_unless(
            hash_equals($token, (string) $request->session()->get('dashboard_token', '')),
            403,
            'Invalid dashboard token.',
        );

        return $next($request);
    }
}
