<?php

namespace App\Http\Controllers;

use App\Models\OrderAuditLog;
use App\Models\Signal;
use App\Models\Trade;
use App\Models\TradingState;
use App\Services\Risk\RiskManager;
use App\Services\Trading\PositionManager;
use App\Services\Upstox\OrderService;
use App\Services\Upstox\UpstoxAuthService;
use App\Support\MarketClock;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        RiskManager $risk,
        PositionManager $positions,
        OrderService $orders,
        UpstoxAuthService $auth,
        MarketClock $clock,
    ): View {
        $openTrades = Trade::open()->latest('id')->get();

        // Quotes need a live token; the dashboard must still render without one.
        $prices = $auth->hasValidToken() ? $positions->lastPricesFor($openTrades) : [];

        $today = $clock->now()->toDateString();

        return view('trading.dashboard', [
            'openTrades' => $openTrades,
            'prices' => $prices,
            'unrealised' => $openTrades->sum(
                fn (Trade $trade) => isset($prices[$trade->symbol]) ? $trade->unrealisedPnl($prices[$trade->symbol]) : 0.0
            ),
            'realisedToday' => $risk->realisedPnlToday(),
            'closedToday' => Trade::where('status', Trade::STATUS_CLOSED)
                ->whereDate('closed_at', $today)
                ->latest('closed_at')
                ->limit(20)
                ->get(),
            'recentSignals' => Signal::latest('generated_at')->limit(15)->get(),
            'recentAudit' => OrderAuditLog::latest('id')->limit(15)->get(),
            'autoTradingEnabled' => $risk->autoTradingEnabled(),
            'state' => TradingState::current(),
            'paperMode' => $orders->isPaperMode(),
            'token' => $auth->token(),
            'marketOpen' => $clock->isOpen(),
            'acceptingEntries' => $clock->acceptsNewEntries(),
            'maxConcurrent' => (int) config('trading.risk.max_concurrent_positions'),
            'maxDailyLoss' => (float) config('trading.risk.max_daily_loss'),
        ]);
    }

    public function signals(Request $request): View
    {
        $signals = Signal::query()
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('symbol'), fn ($query, $symbol) => $query->where('symbol', strtoupper($symbol)))
            ->latest('generated_at')
            ->paginate(50)
            ->withQueryString();

        return view('trading.signals', [
            'signals' => $signals,
            'statuses' => [
                Signal::STATUS_GENERATED,
                Signal::STATUS_QUEUED,
                Signal::STATUS_EXECUTED,
                Signal::STATUS_SKIPPED,
                Signal::STATUS_FAILED,
            ],
        ]);
    }

    /** The kill switch. */
    public function toggleAutoTrading(Request $request, RiskManager $risk): RedirectResponse
    {
        $enable = $request->boolean('enable');

        if ($enable) {
            $risk->enableAutoTrading();
            $message = 'Auto-trading enabled.';
        } else {
            $risk->disableAutoTrading('manual_kill_switch');
            $message = 'Auto-trading halted. Open positions are untouched.';
        }

        return redirect()->route('trading.dashboard')->with('status', $message);
    }
}
