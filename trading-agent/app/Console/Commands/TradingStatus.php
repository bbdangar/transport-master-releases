<?php

namespace App\Console\Commands;

use App\Models\Signal;
use App\Models\Trade;
use App\Services\Risk\RiskManager;
use App\Services\Upstox\OrderService;
use App\Services\Upstox\UpstoxAuthService;
use App\Support\MarketClock;
use Illuminate\Console\Command;

class TradingStatus extends Command
{
    protected $signature = 'trading:status';

    protected $description = 'Show mode, kill-switch state, token validity and today\'s activity';

    public function handle(
        RiskManager $risk,
        UpstoxAuthService $auth,
        OrderService $orders,
        MarketClock $clock,
    ): int {
        $token = $auth->token();

        $this->table(['Item', 'Value'], [
            ['Broker', config('trading.broker')],
            ['Mode', $orders->isPaperMode() ? 'PAPER' : 'LIVE'],
            ['Auto-trading', $risk->autoTradingEnabled() ? 'enabled' : 'DISABLED'],
            ['Market open', $clock->isOpen() ? 'yes' : 'no'],
            ['Accepting entries', $clock->acceptsNewEntries() ? 'yes' : 'no'],
            ['Token', $token === null ? 'missing' : ($token->isExpired() ? 'EXPIRED' : 'valid until '.$token->expires_at->toDateTimeString())],
            ['Open positions', $risk->openPositionCount().' / '.config('trading.risk.max_concurrent_positions')],
            ['Realised P&L today', number_format($risk->realisedPnlToday(), 2)],
            ['Signals today', Signal::whereDate('generated_at', $clock->now()->toDateString())->count()],
            ['Trades today', Trade::whereDate('created_at', $clock->now()->toDateString())->count()],
        ]);

        return self::SUCCESS;
    }
}
