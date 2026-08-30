<?php

namespace App\Http\Controllers;

use App\Exceptions\BrokerException;
use App\Services\Upstox\UpstoxAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Browser half of the Upstox OAuth flow. Upstox tokens expire daily and
 * cannot be refreshed silently, so this pair of routes is the quickest way to
 * re-authorise each morning.
 */
class BrokerAuthController extends Controller
{
    public function redirect(UpstoxAuthService $auth): RedirectResponse
    {
        return redirect()->away($auth->authorizationUrl());
    }

    public function callback(Request $request, UpstoxAuthService $auth): RedirectResponse
    {
        $code = $request->query('code');

        if (blank($code)) {
            return redirect()->route('trading.dashboard')
                ->with('status', 'Upstox did not return an authorization code.');
        }

        try {
            $token = $auth->exchangeCodeForToken($code);
        } catch (BrokerException $e) {
            return redirect()->route('trading.dashboard')
                ->with('status', 'Token exchange failed: '.$e->getMessage());
        }

        return redirect()->route('trading.dashboard')
            ->with('status', 'Upstox token stored, valid until '.$token->expires_at->toDateTimeString().'.');
    }
}
